<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Candidature;
use App\Models\User;
use App\Notifications\Avis;
use App\Notifications\RelanceQuestionnaire;
use App\Services\WhatsappApi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class RelancesTest extends Command
{
    protected $signature = 'evc:relances-test {--simulation : Liste les candidats concernés sans rien envoyer}';

    protected $description = 'Relance par e-mail, une seule fois, les candidats qui n’ont pas commencé leur test d’éligibilité 48 h après son envoi';

    public function handle(WhatsappApi $wa): int
    {
        Candidature::admission()->where('stage', 'eligible')->whereNull('saop_started_at')->whereNull('saop_submitted_at')->get()
            ->filter(fn ($c) => $c->relanceAutoLe()?->isPast())
            ->each(function ($c) use ($wa) {
                $this->line($c->reference.' : test envoyé le '.$c->testEnvoyeLe()->format('d/m/Y H:i'));
                if ($this->option('simulation')) {
                    return;
                }
                try {
                    Notification::route('mail', $c->email)->notify(new RelanceQuestionnaire($c));
                } catch (\Throwable $e) {
                    report($e);   // rien n'est noté : nouvel essai à la prochaine heure

                    return;
                }
                AuditLog::record(Candidature::RELANCE.Candidature::RELANCE_AUTO, $c->reference);
                $parti = $wa->automatique('test', $c->phone, ['nom' => $c->first_name, 'reference' => $c->reference, 'lien' => $c->saopUrl()], $c->id.':'.$c->testEnvoyeLe()->format('YmdHi'), $c->country);
                $parti && AuditLog::record(Candidature::RELANCE.'WhatsApp automatique', $c->reference);
                foreach (User::permission('admin.candidatures')->get() as $u) {
                    rescue(fn () => $u->notify(new Avis('Relance automatique : '.$c->full_name, 'Sans réponse au test depuis 48 h, '.($parti ? 'un e-mail et un message WhatsApp de rappel sont partis ('.$c->reference.').' : 'un e-mail de rappel est parti ('.$c->reference.'). Il reste le message WhatsApp à envoyer d’un clic.'),
                        route('admin.candidature', $c), 'fa-robot', 'info')));
                }
            });

        return self::SUCCESS;
    }
}
