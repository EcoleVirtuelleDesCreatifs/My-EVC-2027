<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Resource;
use App\Models\ResourcePurchase;
use App\Models\Student;
use App\Models\User;
use App\Notifications\Avis;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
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
                $achat = ResourcePurchase::firstOrNew(['resource_id' => $resource->id, 'student_id' => $student->id]);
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
    public function acheterEnLigne(Student $student, Resource $resource, int $amount, string $reference): ?ResourcePurchase
    {
        return DB::transaction(function () use ($student, $resource, $amount, $reference) {
            Resource::lockForUpdate()->findOrFail($resource->id);
            $achat = ResourcePurchase::firstOrNew(['resource_id' => $resource->id, 'student_id' => $student->id]);
            if ($achat->status === 'valide') {
                return null;
            }
            $achat->fill(['amount' => $amount, 'method' => 'XPaye', 'transaction_ref' => mb_substr($reference, 0, 80), 'status' => 'en_attente', 'reason' => null])->save();
            $this->valider($achat, false);

            return $achat;
        });
    }

    public function valider(ResourcePurchase $achat, bool $manuel = true): void
    {
        $this->decider($achat, 'valide', null, $manuel);
        $r = $achat->resource;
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
        AuditLog::record($status === 'valide' ? 'Achat de livre confirmé' : 'Achat de livre refusé', $achat->reference().' — '.$achat->student->name.' — '.fcfa($achat->amount));
    }
}
