<?php

namespace App\Livewire\Concerns;

use App\Models\AuditLog;
use App\Models\Student;
use App\Notifications\Avis;

/** Rappels envoyés à un étudiant depuis l'administration : projets en retard d'abord, sinon ce qui manque pour le certificat. */
trait RappelleProjets
{
    public function rappelerMail(int $id): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        $s = Student::with('user', 'formations', 'certificates')->findOrFail($id);
        if (! $r = $s->rappel()) {
            $this->toast('Rien à rappeler : '.$s->user->name.' est à jour.', 'info');

            return;
        }
        if (AuditLog::where('subject', $s->matricule)->where('action', Student::RAPPEL.'e-mail')->where('created_at', '>', now()->subMinutes(10))->exists()) {
            $this->toast('Un e-mail de rappel est parti il y a moins de 10 minutes.', 'warn');

            return;
        }
        try {
            $s->user->notify(new Avis($r['titre'], $r['intro'], $r['url'], 'fa-clock', $r['retard'] ? 'bad' : 'warn', true, [
                'categorie' => 'VOTRE PARCOURS À L’EVC', 'details' => $r['details'], 'conseil' => $r['suite'], 'actionLabel' => $r['bouton']]));
        } catch (\Throwable $e) {
            report($e);
            $this->toast('L’e-mail n’est pas parti. Réessayez dans un instant ou rappelez par WhatsApp.', 'warn');

            return;
        }
        AuditLog::record(Student::RAPPEL.'e-mail', $s->matricule);
        $this->toast('E-mail de rappel envoyé à '.$s->user->email.'.');
    }

    /** Le message s'ouvre dans WhatsApp ; on garde la trace du clic. */
    public function noterRappelWhatsapp(int $id): void
    {
        abort_unless(auth()->user()->can('admin.etudiants'), 403);
        AuditLog::record(Student::RAPPEL.'WhatsApp', Student::findOrFail($id)->matricule);
    }
}
