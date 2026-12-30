<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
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

        return view('site.livre', ['r' => $resource, 'livreSeo' => $resource, 'autres' => $this->proches($resource), 'ouvert' => $svc->disponiblePublic(), 'total' => OnlinePaymentService::total($resource->prixPublic()),
            'texte' => $texte, 'apercu' => route('livre.apercu', [$resource->id, ApercuLivre::cle($resource)])]);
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
        $d = $request->validate(['nom' => 'required|string|min:3|max:120', 'email' => 'required|email|max:150'],
            ['email.email' => 'Vérifiez votre adresse e-mail : votre livre y sera envoyé.'], ['nom' => 'nom complet', 'email' => 'e-mail']);
        if ($librairie->renvoyerLien($resource, $d['email'])) {
            return redirect()->to($resource->lienPublic().'#acheter')->with('livre_renvoye', true);
        }
        try {
            return redirect()->away($svc->payerLivrePublic($resource, trim($d['nom']), $d['email']));
        } catch (ValidationException $e) {
            return redirect()->to($resource->lienPublic().'#acheter')->withInput($d)->withErrors($e->errors());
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
        abort_unless($x->purchase?->status === 'valide', 403, 'Ce livre s’ouvre dès que le paiement est confirmé.');
        $r = $x->purchase->resource;
        if ($r->isExternal()) {
            return redirect()->away($r->url);
        }
        abort_unless($r->path && Storage::disk('local')->exists($r->path), 404, 'Fichier indisponible pour le moment.');

        return Storage::disk('local')->download($r->path, (Str::slug($r->title) ?: 'livre').'.'.pathinfo($r->path, PATHINFO_EXTENSION));
    }
}
