<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PaymentSchedule;
use App\Models\Setting;
use App\Models\Student;
use App\Notifications\Avis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pénalité de retard (règlement intérieur, art. 5.4) : montant unique ajouté quand le solde d'une formation
 * n'est pas réglé à sa date. Elle forme une ligne à part ; ni le prix de la formation ni les versements ne changent.
 */
class PenaltyService
{
    public static function montant(): int
    {
        return max(0, (int) Setting::get('penalite_retard'));
    }

    /** Phrase « à régler au plus tard le… » du prochain versement ; la pénalité n'est annoncée que si elle s'appliquera. */
    public static function rappelDate(PaymentSchedule $s): string
    {
        $depuis = Setting::get('penalite_depuis');
        $date = $s->due_on->translatedFormat('j F Y');
        if ($s->due_on->copy()->endOfDay()->isPast()) {
            return 'Ce versement devait être réglé au plus tard le '.$date.'.';
        }

        return 'À régler au plus tard le '.$date.'.'.($s->isSolde() && self::montant() && $depuis && $s->due_on->toDateString() >= $depuis
            ? ' Passé cette date, une pénalité de '.fcfa(self::montant()).' s’ajoute.' : '');
    }

    /** Le solde est-il en retard et encore sans pénalité ? */
    public function applicable(PaymentSchedule $s): bool
    {
        return self::montant() > 0 && $s->isSolde() && ! $s->penalty_waived_at && $s->due_on->copy()->endOfDay()->isPast()
            && $s->remaining() > 0 && $s->student->payments->isNotEmpty()
            && ! $s->student->schedules->contains('penalty_for_id', $s->id);
    }

    /** Une seule pénalité par solde : l'index unique protège aussi d'un double passage. */
    public function appliquer(PaymentSchedule $s): ?PaymentSchedule
    {
        $student = $s->student;
        $p = DB::transaction(function () use ($s, $student) {
            PaymentSchedule::lockForUpdate()->findOrFail($s->id);
            $student->refreshAllocation();
            $s = $student->scheduleRows()->firstWhere('id', $s->id);
            if (! $s || ! $this->applicable($s)) {
                return null;
            }

            return $student->schedules()->create(['formation_id' => $s->formation_id, 'label' => 'Pénalité de retard '.$s->formation->code,
                'amount' => self::montant(), 'due_on' => now()->toDateString(), 'penalty_for_id' => $s->id, 'reminded_at' => now()]);
        });
        if (! $p) {
            return null;
        }
        $reste = $s->remaining();
        $student->refreshAllocation();
        AuditLog::record('Pénalité de retard appliquée', $student->matricule.' — '.$s->label.' — '.fcfa($p->amount));
        $student->user->notify(new Avis('Pénalité de retard', $s->label.' n’a pas été réglé avant le '.$s->due_on->translatedFormat('j F Y').' : une pénalité de '.fcfa($p->amount).' s’ajoute. À régler : '.fcfa($reste + $p->amount).'.',
            route('etudiant.paiements'), 'fa-triangle-exclamation', 'bad', true, mailData: [
                'titre' => 'Une pénalité de retard s’ajoute à votre solde', 'categorie' => 'VOTRE SCOLARITÉ',
                'introduction' => 'Votre solde n’a pas été réglé à la date prévue. Conformément au règlement intérieur (article 5.4), une pénalité unique s’ajoute au reste à payer.',
                'libelleMiseEnAvant' => 'TOTAL À RÉGLER', 'miseEnAvant' => fcfa($reste + $p->amount),
                'details' => ['Matricule' => $student->matricule, 'Échéance' => $s->label.', '.$s->due_on->translatedFormat('j F Y'), 'Reste sur le solde' => fcfa($reste), 'Pénalité de retard' => fcfa($p->amount)],
                'actionLabel' => 'Voir mes paiements', 'conseil' => 'En cas de difficulté, écrivez à l’administration par la messagerie MY EVC.',
            ]));

        return $p;
    }

    /** Annulation par l'administration : la pénalité ne reviendra pas pour cette échéance. */
    public function annuler(PaymentSchedule $p): void
    {
        abort_unless($p->penalty_for_id, 404);
        $student = $p->student;
        DB::transaction(function () use ($p) {
            PaymentSchedule::whereKey($p->penalty_for_id)->update(['penalty_waived_at' => now()]);
            $p->delete();
        });
        $student->refreshAllocation();
        AuditLog::record('Pénalité de retard annulée', $student->matricule.' — '.$p->label.' — '.fcfa($p->amount));
        $student->user->notify(new Avis('Pénalité annulée', 'La pénalité de '.fcfa($p->amount).' a été retirée. Reste à régler : '.fcfa($student->balance()).'.', route('etudiant.paiements'), 'fa-circle-check', 'ok', true));
    }

    /**
     * Date limite du solde : 1 mois (CM) ou 2 mois (DG) après le premier versement, selon le délai réglé sur la formation.
     * Un versement fait avant la rentrée compte à partir de la rentrée.
     */
    public function fixerSolde(Student $student, int $formationId, Carbon $verse): void
    {
        $solde = $student->schedules->first(fn ($s) => $s->formation_id === $formationId && $s->isSolde());
        if (! $solde) {
            return;
        }
        $solde->update(['due_on' => $this->limite($solde, $student, $verse)->toDateString()]);
    }

    public function limite(PaymentSchedule $solde, Student $student, Carbon $verse): Carbon
    {
        $rentree = $student->enrollments()->where('formation_id', $solde->formation_id)->first()?->promotion?->starts_on;
        $debut = $rentree && $rentree->gt($verse) ? $rentree->copy() : $verse->copy();
        $jours = (int) $solde->formation->balance_after_days;

        return $jours && $jours % 30 === 0 ? $debut->addMonthsNoOverflow(intdiv($jours, 30)) : $debut->addDays($jours);
    }
}
