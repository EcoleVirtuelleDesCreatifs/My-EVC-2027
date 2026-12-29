<?php

namespace App\Console\Commands;

use App\Models\Convention;
use App\Notifications\Avis;
use Illuminate\Console\Command;

/** Rappels de fin de stage : le dernier jour, puis 7 jours après si le rapport n'est toujours pas déposé. */
class RappelsStage extends Command
{
    protected $signature = 'evc:stages {--dry-run : Afficher sans envoyer}';

    protected $description = 'Rappeler aux étudiants de déposer leur rapport de stage';

    public function handle(): int
    {
        $rows = Convention::with('student.user')->where('status', 'validee')
            ->where(fn ($q) => $q->whereDate('ends_on', now()->toDateString())->orWhereDate('ends_on', now()->subDays(7)->toDateString()))->get();
        foreach ($rows as $c) {
            $this->line($c->student->user->name.' — '.$c->company_name);
            if (! $this->option('dry-run')) {
                $c->student->user->notify(new Avis('Rapport de stage à déposer', 'Votre stage chez '.$c->company_name.' s’est terminé le '.$c->ends_on->translatedFormat('j F Y').'. Faites remplir et signer la fiche de notation par votre maître de stage, puis déposez-la avec votre rapport dans votre e-convention.',
                    route('etudiant.convention'), 'fa-file-contract', 'warn', true));
            }
        }
        $this->info($rows->count().' rappel(s) de rapport de stage'.($this->option('dry-run') ? ' (test, rien envoyé)' : '').'.');

        return self::SUCCESS;
    }
}
