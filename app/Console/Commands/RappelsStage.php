<?php

namespace App\Console\Commands;

use App\Models\Convention;
use App\Notifications\Avis;
use Illuminate\Console\Command;

/** Fin de stage : ouverture du dépôt 3 jours avant, rappel le dernier jour, puis 7 jours après si rien n'est déposé. */
class RappelsStage extends Command
{
    protected $signature = 'evc:stages {--dry-run : Afficher sans envoyer}';

    protected $description = 'Rappeler aux étudiants de déposer leur rapport de stage et leur fiche de notation';

    public function handle(): int
    {
        $total = 0;
        foreach ([Convention::DEPOT_AVANCE, 0, -7] as $jours) {
            foreach (Convention::with('student.user')->where('status', 'validee')->whereDate('ends_on', now()->addDays($jours)->toDateString())->get() as $c) {
                $total++;
                $this->line($c->student->user->name.' — '.$c->company_name);
                if ($this->option('dry-run')) {
                    continue;
                }
                $fin = $c->ends_on->translatedFormat('j F Y');
                [$titre, $debut] = $jours > 0 ? ['Votre stage se termine bientôt', 'Votre stage chez '.$c->company_name.' se termine le '.$fin.'. Le dépôt est ouvert.']
                    : ['Rapport de stage à déposer', 'Votre stage chez '.$c->company_name.($jours === 0 ? ' se termine aujourd’hui.' : ' s’est terminé le '.$fin.'.')];
                $c->student->user->notify(new Avis($titre, $debut.' Faites remplir et signer la fiche de notation par votre maître de stage, puis déposez-la avec votre rapport dans votre e-convention.',
                    route('etudiant.convention'), 'fa-file-contract', 'warn', true));
            }
        }
        $this->info($total.' rappel(s) de rapport de stage'.($this->option('dry-run') ? ' (test, rien envoyé)' : '').'.');

        return self::SUCCESS;
    }
}
