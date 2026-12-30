<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OnlinePayment;
use App\Models\Resource;
use App\Models\ResourcePurchase;
use App\Models\Student;
use App\Models\User;
use App\Notifications\Avis;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Vente des livres de la bibliothèque. Ces montants restent à part des versements de la formation. */
class LibrairieService
{
    public function declarer(Student $student, Resource $resource, string $method, ?string $reference, ?UploadedFile $proof = null): ResourcePurchase
    {
        $path = $proof?->store('achats-livres', 'local') ?: null;
        try {
            $achat = DB::transaction(function () use ($student, $resource, $method, $reference, $path) {
                Resource::lockForUpdate()->findOrFail($resource->id);
                $achat = ResourcePurchase::firstOrNew(['resource_id' => $resource->id, 'student_id' => $student->id, 'support' => 'numerique']);
                if ($achat->exists && $achat->status !== 'refuse') {
                    throw ValidationException::withMessages(['achat' => $achat->status === 'valide' ? 'Vous avez déjà acheté ce livre.' : 'Votre paiement est déjà en cours de vérification.']);
                }
                $ancienne = $achat->proof_path;
                $achat->fill(['amount' => $resource->price, 'method' => $method, 'transaction_ref' => $reference ?: null, 'proof_path' => $path,
                    'status' => 'en_attente', 'reason' => null, 'decided_by' => null, 'decided_at' => null])->save();
                if ($ancienne) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete($ancienne));
                }

                return $achat;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
        AuditLog::record('Achat de livre déclaré', $achat->reference().' — '.$student->name.' — '.$resource->title);
        User::permission('admin.finances')->where('status', 'actif')->get()->each->notify(new Avis('Livre à vérifier',
            $student->name.' a déclaré '.fcfa($achat->amount).' par '.$method.' pour « '.$resource->title.' ».', route('admin.ventes'), 'fa-cart-shopping', 'cor'));

        return $achat;
    }

    /** Livre payé en ligne et confirmé par XPaye ; null s'il était déjà acheté. */
    public function acheterEnLigne(OnlinePayment $x, Resource $resource, int $amount, string $reference): ?ResourcePurchase
    {
        return DB::transaction(function () use ($x, $resource, $amount, $reference) {
            Resource::lockForUpdate()->findOrFail($resource->id);
            if ($x->support === 'papier') {
                return $this->commanderPapier($x, $resource, $amount, $reference);
            }
            $achat = $x->student_id
                ? ResourcePurchase::firstOrNew(['resource_id' => $resource->id, 'student_id' => $x->student_id, 'support' => 'numerique'])
                : ResourcePurchase::firstOrNew(['resource_id' => $resource->id, 'student_id' => null, 'support' => 'numerique', 'buyer_email' => $x->buyer_email], ['buyer_name' => $x->buyer_name]);
            if ($achat->status === 'valide') {
                return null;
            }
            $achat->fill(['amount' => $amount, 'method' => 'XPaye', 'transaction_ref' => mb_substr($reference, 0, 80), 'status' => 'en_attente', 'reason' => null])->save();
            $this->valider($achat, false);

            return $achat;
        });
    }

    /** Livre imprimé payé : une commande à préparer, et le stock diminué. L'argent est reçu : elle est enregistrée même si le stock vient de s'épuiser. */
    private function commanderPapier(OnlinePayment $x, Resource $resource, int $amount, string $reference): ResourcePurchase
    {
        $stock = Resource::whereKey($resource->id)->value('stock');
        if ($stock !== null) {
            Resource::whereKey($resource->id)->toBase()->update(['stock' => max(0, $stock - $x->quantity)]);
        }
        $achat = ResourcePurchase::create(['resource_id' => $resource->id, 'student_id' => $x->student_id, 'buyer_name' => $x->buyer_name, 'buyer_email' => $x->buyer_email, 'support' => 'papier',
            'quantity' => $x->quantity, 'shipping' => $x->shipping, 'delivery' => $x->delivery, 'delivery_status' => 'a_preparer', 'amount' => $amount, 'method' => 'XPaye',
            'transaction_ref' => mb_substr($reference, 0, 80), 'status' => 'en_attente']);
        $this->decider($achat, 'valide', null, false);
        $manque = $stock !== null && $stock < $x->quantity;
        DB::afterCommit(function () use ($achat, $x, $manque) {
            rescue(fn () => $this->ecrirePapier($achat->fresh(), 'Votre commande est confirmée', 'Merci pour votre achat. Votre paiement est confirmé et nous préparons votre livre.',
                ($x->delivery['retrait'] ?? false) ? 'Vous recevrez un e-mail dès que votre livre peut être retiré.' : 'Vous recevrez un e-mail au départ de votre livre. Le livreur vous appellera au numéro indiqué.'));
            rescue(fn () => User::permission('admin.finances')->where('status', 'actif')->get()->each->notify(new Avis($manque ? 'Livre à expédier, stock insuffisant' : 'Livre à expédier',
                $achat->acheteur().' : « '.$achat->resource->title.' » × '.$achat->quantity.', '.($x->delivery['zone'] ?? '').'.'.($manque ? ' Il manque des exemplaires : prévenez l’acheteur.' : ''), route('admin.livraisons'), 'fa-truck', $manque ? 'bad' : 'cor', true)));
        });

        return $achat;
    }

    /** Étape suivante d'une commande imprimée ; l'acheteur est prévenu au départ ou à la mise à disposition. */
    public function avancerLivraison(ResourcePurchase $achat, ?string $message = null): void
    {
        $suite = ['a_preparer' => ['expedie', 'shipped_at'], 'expedie' => ['livre', 'delivered_at']][$achat->delivery_status] ?? null;
        abort_unless($achat->papier() && $achat->status === 'valide' && $suite, 409, 'Cette commande a déjà été traitée.');
        $achat->update(['delivery_status' => $suite[0], $suite[1] => now()]);
        AuditLog::record('Commande de livre : '.mb_strtolower($achat->etatLivraison()), $achat->reference().' — '.$achat->acheteur().' — '.$achat->resource->title);
        if ($suite[0] === 'expedie') {
            $retrait = $achat->delivery['retrait'] ?? false;
            rescue(fn () => $this->ecrirePapier($achat, $retrait ? 'Votre livre est prêt à être retiré' : 'Votre livre est en route',
                $retrait ? 'Votre livre vous attend : '.$achat->delivery['zone'].'.' : 'Votre livre vient de partir. Le livreur vous appellera au numéro indiqué.', $message));
        }
    }

    private function ecrirePapier(ResourcePurchase $achat, string $titre, string $introduction, ?string $conseil): void
    {
        $r = $achat->resource;
        $url = $achat->student_id ? route('etudiant.bibliotheque', ['rayon' => 'achats']) : $achat->onlinePayment->suivi();
        $avis = new Avis($titre, '« '.$r->title.' » : '.$introduction, $url, 'fa-truck', 'ok', true, mailData: ($achat->student_id ? [] : ['nom' => $achat->buyer_name]) + [
            'titre' => $titre, 'categorie' => 'LIBRAIRIE EVC', 'introduction' => $introduction, 'libelleMiseEnAvant' => 'VOTRE COMMANDE', 'miseEnAvant' => $r->title.' × '.$achat->quantity,
            'details' => ['Référence' => $achat->reference()] + \App\Support\CommandePapier::lignes($achat->delivery), 'actionLabel' => 'Suivre ma commande', 'conseil' => $conseil,
        ] + ($achat->student_id ? [] : ['aideAction' => 'Aucun compte n’est nécessaire.', 'signature' => 'Merci de votre confiance.']));
        $achat->student_id ? $achat->student->user->notify($avis) : Notification::route('mail', $achat->buyer_email)->notify($avis);
    }

    public function valider(ResourcePurchase $achat, bool $manuel = true): void
    {
        $this->decider($achat, 'valide', null, $manuel);
        $r = $achat->resource;
        if (! $achat->student_id) {
            DB::afterCommit(fn () => rescue(fn () => $this->envoyerLien($achat->fresh())));   // un e-mail en échec ne bloque pas la vente

            return;
        }
        DB::afterCommit(fn () => $achat->student->user->notify(new Avis('Votre livre est disponible', 'Paiement confirmé : « '.$r->title.' » est prêt à être téléchargé.',
            route('etudiant.ressource', $r), 'fa-book', 'ok', true, mailData: [
                'titre' => 'Votre livre est prêt', 'categorie' => 'BIBLIOTHÈQUE EVC',
                'introduction' => 'Merci pour votre achat. Votre paiement est confirmé et « '.$r->title.' » vous attend.',
                'libelleMiseEnAvant' => 'PRIX DU LIVRE', 'miseEnAvant' => fcfa($achat->amount),
                'details' => array_filter(['Référence de l’achat' => $achat->reference(), 'Livre' => $r->title, 'Moyen de paiement' => $achat->method, 'Référence de transaction' => $achat->transaction_ref]),
                'actionLabel' => 'Télécharger mon livre',
                'etapes' => ['Téléchargez votre livre avec le bouton ci-dessous.', 'Retrouvez votre reçu PDF dans MY EVC : Bibliothèque › Mes achats et reçus.'], 'conseil' => 'Ce livre reste téléchargeable depuis votre compte MY EVC, même après votre formation. Merci de ne pas le partager.',
            ])));
    }

    /** Achat déjà payé avec cet e-mail : le lien repart à cette adresse, jamais à l'écran. */
    public function renvoyerLien(Resource $livre, string $email): bool
    {
        $achat = ResourcePurchase::where(['resource_id' => $livre->id, 'buyer_email' => $email, 'support' => 'numerique', 'status' => 'valide'])->whereNull('student_id')->first();
        if ($achat) {
            $this->envoyerLien($achat);
        }

        return (bool) $achat;
    }

    /** Acheteur sans compte : l'e-mail contient l'adresse privée de sa commande (livre et reçu). */
    private function envoyerLien(ResourcePurchase $achat): void
    {
        $r = $achat->resource;
        Notification::route('mail', $achat->buyer_email)->notify(new Avis('Votre livre est disponible', 'Paiement confirmé : « '.$r->title.' » est prêt à être téléchargé.',
            $achat->onlinePayment->suivi(), 'fa-book', 'ok', true, mailData: [
                'nom' => $achat->buyer_name, 'titre' => 'Votre livre est prêt', 'categorie' => 'LIBRAIRIE EVC',
                'introduction' => 'Merci pour votre achat. Votre paiement est confirmé et « '.$r->title.' » vous attend.',
                'libelleMiseEnAvant' => 'PRIX DU LIVRE', 'miseEnAvant' => fcfa($achat->amount),
                'details' => array_filter(['Référence de l’achat' => $achat->reference(), 'Livre' => $r->title, 'Référence de transaction' => $achat->transaction_ref]),
                'actionLabel' => 'Télécharger mon livre', 'aideAction' => 'Aucun compte n’est nécessaire.',
                'conseil' => 'Gardez cet e-mail : ce lien personnel vous donne accès au livre et à votre reçu. Merci de ne pas le partager.',
                'signature' => 'Merci de votre confiance.',
            ]));
    }

    public function refuser(ResourcePurchase $achat, string $motif): void
    {
        $this->decider($achat, 'refuse', $motif);
        $achat->student->user->notify(new Avis('Paiement du livre à revoir', '« '.$achat->resource->title.' » : '.$motif,
            route('etudiant.bibliotheque'), 'fa-circle-exclamation', 'bad', true));
    }

    private function decider(ResourcePurchase $achat, string $status, ?string $motif = null, bool $manuel = true): void
    {
        DB::transaction(function () use ($achat, $status, $motif, $manuel) {
            $x = ResourcePurchase::lockForUpdate()->findOrFail($achat->id);
            abort_unless($x->status === 'en_attente', 409, 'Cet achat a déjà été traité.');
            $x->update(['status' => $status, 'reason' => $motif, 'decided_by' => $manuel ? auth()->id() : null, 'decided_at' => now()]);
        });
        $achat->refresh();
        AuditLog::record($status === 'valide' ? 'Achat de livre confirmé' : 'Achat de livre refusé', $achat->reference().' — '.$achat->acheteur().' — '.fcfa($achat->amount));
    }
}
