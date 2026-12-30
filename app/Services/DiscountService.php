<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Discount;
use App\Models\Formation;
use App\Models\Student;
use App\Models\User;
use App\Notifications\Avis;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remise commerciale sur l'échéancier d'un étudiant : réduit les montants dus sur
 * la formation concernée, en commençant par l'échéance la plus tardive (Solde).
 * Les versements déjà reçus restent acquis et peuvent créer un avoir.
 */
class DiscountService
{
    /**
     * Applique une remise ($type = 'percent' | 'fixed') sur les échéances de $formation de l'étudiant.
     *
     * @throws ValidationException quand l'étudiant n'est pas inscrit à la formation ou plus rien n'est dû
     */
    public function apply(Student $student, Formation $formation, string $type, int $value, ?string $label, ?User $by): Discount
    {
        abort_unless(in_array($type, ['percent', 'fixed']), 422);
        abort_unless($value > 0, 422);

        $student->loadMissing('schedules');
        $schedules = $student->schedules->where('formation_id', $formation->id)->whereNull('penalty_for_id')->sortBy([['due_on', 'desc'], ['id', 'desc']]);

        if ($schedules->isEmpty()) {
            throw ValidationException::withMessages(['remiseFormation' => 'Aucune échéance pour cette formation sur l’échéancier de l’étudiant.']);
        }

        $totalFormation = (int) $schedules->sum('amount');
        $amount = $type === 'percent' ? (int) round($totalFormation * min($value, 100) / 100) : $value;
        $amount = min($amount, $totalFormation);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['remiseValeur' => 'Le montant de la remise est nul.']);
        }

        return DB::transaction(function () use ($student, $formation, $type, $value, $amount, $label, $by) {
            $discount = $student->discounts()->create([
                'formation_id' => $formation->id,
                'type' => $type, 'value' => $value, 'amount' => $amount,
                'label' => $label ?: null, 'created_by' => $by?->id,
            ]);

            // Imputation de la remise de l'échéance la plus tardive vers la plus ancienne.
            $reste = $amount;
            foreach ($student->schedules->where('formation_id', $formation->id)->whereNull('penalty_for_id')->sortBy([['due_on', 'desc'], ['id', 'desc']]) as $s) {
                $cut = min($reste, $s->amount);
                if ($cut > 0) {
                    $s->decrement('amount', $cut);
                    $reste -= $cut;
                }
                if ($reste <= 0) {
                    break;
                }
            }

            $student->refreshAllocation();
            $student->loadMissing('user');
            $intitule = $discount->intitule();
            AuditLog::record('Remise étudiant : '.$intitule.' sur '.$formation->code, $student->matricule.' — '.fcfa($amount).' retranchés'.($label ? ' ('.$label.')' : ''));

            $student->user->notify(new Avis('Une remise vous a été accordée', $intitule.' sur la formation « '.$formation->name.' » : votre échéancier est réduit de '.fcfa($amount).'. Nouveau reste à régler : '.fcfa($student->balance()).'.', route('etudiant.paiements'),
                'fa-percent', 'ok', true, mailData: [
                    'titre' => 'Remise accordée sur votre formation', 'categorie' => 'VOTRE SCOLARITÉ',
                    'introduction' => 'Une remise'.($label ? ' (« '.$label.' »)' : '').' de '.$intitule.' a été appliquée à la formation « '.$formation->name.' », soit '.fcfa($amount).' déduits de votre échéancier.',
                    'libelleMiseEnAvant' => 'NOUVEAU RESTE À RÉGLER', 'miseEnAvant' => fcfa($student->balance()),
                    'details' => array_filter(['Matricule' => $student->matricule, 'Formation' => $formation->name, 'Remise' => $intitule.' (−'.fcfa($amount).')',
                        'Motif' => $label, 'Total de vos formations' => fcfa($student->totalDue())]),
                    'actionLabel' => 'Voir mon échéancier', 'actionUrl' => route('etudiant.paiements'),
                ]));

            return $discount;
        });
    }
}
