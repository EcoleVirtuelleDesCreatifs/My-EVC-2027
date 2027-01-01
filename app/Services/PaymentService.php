<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Candidature;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\Student;
use App\Notifications\Avis;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
        DB::afterCommit(fn () => $this->prevenir($student, new Avis('Paiement reçu', number_format($amount, 0, ',', ' ').' FCFA reçus par '.$method.'. Reçu '.$payment->receipt_number.' disponible.'.($prochain ? ' Prochain versement : '.$prochain : ''),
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

    /** L'argent est déjà enregistré : un e-mail refusé est signalé dans le journal, jamais présenté comme un échec (risque de double saisie). */
    private function prevenir(Student $student, Avis $avis): void
    {
        rescue(fn () => $student->user->notify($avis));
    }

    /** Correction d'un versement mal saisi. Le numéro de reçu ne change pas ; solde, échéancier et reçu PDF suivent. */
    public function modifier(Payment $payment, int $amount, string $method, ?string $reference, Carbon $paidOn, ?int $scheduleId): void
    {
        $this->verrouiller($payment);
        $student = $payment->student;
        $avant = $this->resume($payment);
        $dates = $this->datesSoldes($student);
        DB::transaction(function () use ($payment, $amount, $method, $reference, $paidOn, $scheduleId) {
            $payment->update(['amount' => $amount, 'method' => $method, 'transaction_ref' => $reference, 'paid_on' => $paidOn->toDateString(), 'payment_schedule_id' => $scheduleId]);
            if ($c = Candidature::where('first_payment_id', $payment->id)->first()) {
                $c->update(['first_payment' => ['amount' => $amount, 'method' => $method, 'transaction_ref' => $reference, 'paid_on' => $paidOn->toDateString()] + (array) $c->first_payment]);
            }
        });
        $this->apresCorrection($student, $dates);
        $apres = $this->resume($payment);
        if ($avant === $apres) {
            return;
        }
        AuditLog::record('Versement modifié', $student->matricule.' — '.$payment->receipt_number.' : '.$avant.' → '.$apres);
        $this->prevenir($student, new Avis('Versement corrigé', 'Le reçu '.$payment->receipt_number.' a été corrigé : '.$apres.'. Reste à régler : '.fcfa($student->balance()).'.', route('etudiant.paiements'), 'fa-pen', 'info', true));
    }

    /** Suppression d'un versement enregistré par erreur ; la trace complète reste dans le journal. */
    public function supprimer(Payment $payment): void
    {
        $this->verrouiller($payment);
        $student = $payment->student;
        $dates = $this->datesSoldes($student);
        DB::transaction(function () use ($payment) {
            Candidature::where('first_payment_id', $payment->id)->get()->each->update(['first_payment_id' => null, 'first_payment' => null]);
            if ($payment->receipt_number > (string) Setting::get('recu_dernier_supprime')) {
                Setting::put('recu_dernier_supprime', $payment->receipt_number);
            }
            $payment->delete();
        });
        $this->apresCorrection($student, $dates);
        AuditLog::record('Versement supprimé', $student->matricule.' — '.$payment->receipt_number.' : '.$this->resume($payment));
        $this->prevenir($student, new Avis('Versement annulé', 'Le reçu '.$payment->receipt_number.' ('.fcfa($payment->amount).') avait été enregistré par erreur et n’est plus valable. Reste à régler : '.fcfa($student->balance()).'.', route('etudiant.paiements'), 'fa-rotate-left', 'warn', true));
    }

    private function verrouiller(Payment $payment): void
    {
        if ($payment->enLigne()) {
            throw ValidationException::withMessages(['versementLigne' => 'Ce versement a été encaissé en ligne par XPaye : il ne se modifie pas et ne se supprime pas ici.']);
        }
    }

    private function resume(Payment $p): string
    {
        return fcfa($p->amount).', '.$p->method.', '.$p->paid_on->format('d/m/Y').($p->publicTransactionRef() ? ', réf. '.$p->publicTransactionRef() : '');
    }

    /** Formations dont la date du solde découle encore du premier versement ; une date fixée à la main n'est pas retouchée. */
    private function datesSoldes(Student $student): array
    {
        $student->refreshAllocation();
        $svc = app(PenaltyService::class);

        return $student->schedules->pluck('formation_id')->unique()->filter(function ($f) use ($student, $svc) {
            $premier = $this->premier($student, $f);
            $solde = $student->schedules->first(fn ($s) => $s->formation_id === $f && $s->isSolde());

            return $premier && $solde && $svc->limite($solde, $student, $premier)->isSameDay($solde->due_on);
        })->all();
    }

    private function apresCorrection(Student $student, array $formations): void
    {
        $student->refreshAllocation();
        foreach ($formations as $f) {
            if ($premier = $this->premier($student, $f)) {
                app(PenaltyService::class)->fixerSolde($student, $f, $premier);
            }
        }
        $student->refreshAllocation();
    }

    private function premier(Student $student, int $formation): ?Carbon
    {
        $lignes = $student->schedules->where('formation_id', $formation)->pluck('id');

        return $student->payments->whereIn('payment_schedule_id', $lignes)->min('paid_on')?->copy();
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
