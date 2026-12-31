<?php

namespace App\Livewire\Concerns;

use App\Models\AuditLog;
use App\Models\Student;

/** Relances de paiement envoyées depuis la page Finances ou la fiche d'un étudiant. */
trait RelanceSolde
{
    /** Relance du solde par e-mail : tout ce qui reste à payer. */
    public function relancerSolde(int $studentId): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        $s = Student::with('user', 'schedules.formation', 'payments')->findOrFail($studentId);
        if (! $r = $s->relanceSolde()) {
            $this->toast('Rien à relancer : '.$s->user->name.' n’a plus rien à payer.', 'info');

            return;
        }
        if (AuditLog::where('subject', 'like', $s->matricule.' —%')->where('action', 'like', Student::RELANCE_SOLDE.'e-mail%')->where('created_at', '>', now()->subMinutes(10))->exists()) {
            $this->toast('Un e-mail de relance est parti il y a moins de 10 minutes.', 'warn');

            return;
        }
        try {
            $s->envoyerRelanceSolde($r);
        } catch (\Throwable $e) {
            report($e);
            $this->toast('L’e-mail n’est pas parti. Réessayez dans un instant ou relancez par WhatsApp.', 'warn');

            return;
        }
        $this->toast('Relance envoyée à '.$s->user->email.'.');
    }

    /** Le message s'ouvre dans WhatsApp ; on garde la trace du clic. */
    public function noterRelanceWhatsapp(int $studentId): void
    {
        abort_unless(auth()->user()->can('admin.finances'), 403);
        AuditLog::record(Student::RELANCE_SOLDE.'WhatsApp', Student::findOrFail($studentId)->matricule.' — solde');
    }
}
