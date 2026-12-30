<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Student;
use App\Notifications\Avis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function record(Student $student, int $amount, string $method, ?string $reference = null, ?Carbon $paidOn = null, ?string $note = null, ?int $scheduleId = null): Payment
    {
        $avant = $student->allocation();
        $payment = DB::transaction(function () use ($student, $amount, $method, $reference, $paidOn, $note, $scheduleId) {
            $schedule = $scheduleId ? $student->schedules->firstWhere('id', $scheduleId) : $student->nextSchedule();

            return Payment::create([
                'receipt_number' => Payment::nextReceiptNumber(), 'student_id' => $student->id,
                'payment_schedule_id' => $schedule?->id, 'amount' => $amount, 'method' => $method,
                'transaction_ref' => $reference, 'paid_on' => ($paidOn ?? now())->toDateString(),
                'recorded_by' => auth()->id(), 'note' => $note,
            ]);
        });

        $student->refreshAllocation();
        $this->fixerSoldes($student, $avant, $payment);
        AuditLog::record('Paiement enregistré', $payment->receipt_number.' — '.$student->name.' — '.number_format($amount, 0, ',', ' ').' FCFA');
        $suite = $student->nextSchedule();
        $prochain = $suite && ! $suite->isPenalty() ? fcfa($suite->remaining()).'. '.PenaltyService::rappelDate($suite) : null;
        DB::afterCommit(fn () => $student->user->notify(new Avis('Paiement reçu', number_format($amount, 0, ',', ' ').' FCFA reçus par '.$method.'. Reçu '.$payment->receipt_number.' disponible.'.($prochain ? ' Prochain versement : '.$prochain : ''),
            route('etudiant.paiements'), 'fa-receipt', 'ok', true, mailData: [
                'titre' => 'Votre paiement a bien été enregistré', 'categorie' => 'CONFIRMATION DE PAIEMENT',
                'introduction' => 'Merci pour votre versement. L’administration de l’EVC a enregistré votre paiement. Retrouvez son récapitulatif ci-dessous et votre reçu dans votre espace étudiant.',
                'libelleMiseEnAvant' => 'MONTANT DU VERSEMENT', 'miseEnAvant' => number_format($amount, 0, ',', ' ').' FCFA',
                'details' => array_filter([
                    'Référence du reçu' => $payment->receipt_number, 'Matricule étudiant' => $student->matricule,
                    'Date du versement' => $payment->paid_on->locale('fr')->translatedFormat('j F Y'),
                    'Moyen de paiement' => $method, 'Référence de transaction' => $reference,
                    'Prochain versement' => $prochain,
                ], fn ($value) => $value !== null && $value !== ''),
                'actionLabel' => 'Consulter mon reçu',
                'etapes' => ['Connectez-vous à votre compte MY EVC.', 'Ouvrez la rubrique Paiements pour consulter votre échéancier et télécharger le reçu PDF correspondant.'],
                'conseil' => 'Conservez votre reçu. Pour toute question ou correction, contactez l’administration via la messagerie MY EVC en précisant la référence du reçu.',
            ])));

        return $payment;
    }

    /** Premier versement d'une formation : il fixe la date limite du solde. */
    private function fixerSoldes(Student $student, array $avant, Payment $payment): void
    {
        $apres = $student->allocation();
        foreach ($student->schedules->groupBy('formation_id') as $formation => $lignes) {
            $somme = fn (array $a) => $lignes->sum(fn ($s) => $a[$s->id] ?? 0);
            if ($somme($avant) === 0 && $somme($apres) > 0) {
                app(PenaltyService::class)->fixerSolde($student, (int) $formation, $payment->paid_on);
            }
        }
        $student->refreshAllocation();
    }
}
