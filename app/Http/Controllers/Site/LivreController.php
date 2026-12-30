<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\DeliveryZone;
use App\Models\OnlinePayment;
use App\Models\Resource;
use App\Services\LibrairieService;
use App\Services\OnlinePaymentService;
use App\Support\ApercuLivre;
use App\Support\TexteRiche;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Librairie publique et page de vente d'un livre, ouvertes à tous : les étudiants en partagent l'adresse. */
class LivreController extends Controller
{
    /** Librairie : tous les livres en vente, avec un filtre par rayon s'il y en a plusieurs. */
    public function index(Request $request)
    {
        $tous = Resource::enVente()->latest()->get();
        $rayons = array_intersect_key(Resource::CATEGORIES, $tous->countBy('category')->all());
        $rayon = isset($rayons[$request->query('rayon')]) ? $request->query('rayon') : null;

        return view('site.livres', ['livres' => $rayon ? $tous->where('category', $rayon) : $tous, 'rayons' => $rayons, 'rayon' => $rayon]);
    }

    public function show(Request $request, Resource $resource, OnlinePaymentService $svc)
    {
        abort_unless($resource->partageable(), 404);
        if ($request->path() !== ltrim((string) parse_url($resource->lienPublic(), PHP_URL_PATH), '/')) {
            return redirect()->to($resource->lienPublic(), 301);   // titre modifié depuis le partage
        }

        $texte = TexteRiche::nettoyer($resource->presentation(), false);
        // « Au programme : » saisi en simple paragraphe devient un vrai intertitre, lisible par les moteurs.
        $texte = preg_replace('#<p>\s*(?:<(?:strong|b)>)?\s*Au programme\s*:?\s*(?:</(?:strong|b)>)?\s*:?\s*</p>#iu', '<h2>Au programme</h2>', $texte);

        return view('site.livre', ['r' => $resource, 'livreSeo' => $resource, 'autres' => $this->proches($resource), 'ouvert' => $svc->disponiblePublic(), 'zones' => $zones = $resource->papierDisponible() ? DeliveryZone::actives()->get() : collect(), 'grille' => $this->grille($resource, $zones),
            'texte' => $texte, 'apercu' => route('livre.apercu', [$resource->id, ApercuLivre::cle($resource)])]);
    }

    /** Montants affichés pendant le choix ; le prix payé est toujours recalculé à l'envoi. */
    private function grille(Resource $r, \Illuminate\Support\Collection $zones): array
    {
        $ligne = fn (int $livre, int $livraison) => [$livre, $livraison, OnlinePaymentService::total($livre + $livraison) - $livre - $livraison, OnlinePaymentService::total($livre + $livraison)];
        $g = $r->numerique() ? ['numerique' => $ligne($r->prix('numerique', true), 0)] : [];
        foreach ($zones as $z) {
            foreach (range(1, $r->maxExemplaires()) as $n) {
                $g['papier'][$z->id][$n] = $ligne($r->prix('papier', true) * $n, (int) $z->fee);
            }
        }

        return $g;
    }

    /** Autres livres à proposer : d'abord ceux des mêmes formations. */
    private function proches(Resource $r): \Illuminate\Support\Collection
    {
        $ids = $r->formations->pluck('id');

        return Resource::enVente()->whereKeyNot($r->id)->with('formations')->latest()->get()
            ->sortByDesc(fn ($x) => $x->formations->pluck('id')->intersect($ids)->count())->take(4)->values();
    }

    public function acheter(Request $request, Resource $resource, OnlinePaymentService $svc, LibrairieService $librairie)
    {
        abort_unless($resource->partageable(), 404);
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $d = $request->validate(['support' => 'nullable|in:numerique,papier', 'nom' => 'required|string|min:3|max:120', 'email' => 'required|email|max:150'],
            ['email.email' => 'Vérifiez votre adresse e-mail : votre confirmation y sera envoyée.'], ['nom' => 'nom complet', 'email' => 'e-mail']);
        $papier = $request->input('support') === 'papier' || ! $resource->numerique();
        if (! $papier && $librairie->renvoyerLien($resource, $d['email'])) {
            return redirect()->to($resource->lienPublic().'#acheter')->with('livre_renvoye', true);
        }
        try {
            return redirect()->away($svc->payerLivrePublic($resource, trim($d['nom']), $d['email'], $papier ? $request->only('quantite', 'zone', 'telephone', 'ville', 'adresse', 'pays', 'precision') : null));
        } catch (ValidationException $e) {
            return redirect()->to($resource->lienPublic().'#acheter')->withInput($request->except('_token'))->withErrors($e->errors());
        }
    }

    /** Image affichée par WhatsApp, Facebook ou LinkedIn sous le lien partagé. */
    public function apercu(Resource $resource)
    {
        abort_unless($resource->partageable(), 404);

        return response()->file(ApercuLivre::fichier($resource), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }

    public function telecharger(string $token)
    {
        $x = OnlinePayment::with('purchase.resource')->where('buyer_token', $token)->firstOrFail();
        abort_unless($x->purchase?->status === 'valide' && ! $x->purchase->papier(), 403, 'Ce livre s’ouvre dès que le paiement est confirmé.');
        $r = $x->purchase->resource;
        if ($r->isExternal()) {
            return redirect()->away($r->url);
        }
        abort_unless($r->path && Storage::disk('local')->exists($r->path), 404, 'Fichier indisponible pour le moment.');

        return Storage::disk('local')->download($r->path, (Str::slug($r->title) ?: 'livre').'.'.pathinfo($r->path, PATHINFO_EXTENSION));
    }
}
