<?php

namespace App\Console\Commands;

use App\Models\Assignment;
use App\Models\Student;
use App\Notifications\Avis;
use Illuminate\Console\Command;

/** Projets à rendre : un rappel deux jours avant la date limite, un autre quand elle est dépassée. Un seul envoi par date limite. */
class RappelsProjets extends Command
{
    public const AVANT = 2;

    /** Au-delà, le retard est ancien : pas d'e-mail (évite d'écrire pour de vieux projets). */
    public const RETARD_MAX = 7;

    protected $signature = 'evc:rappels-projets {--dry-run : Afficher sans envoyer}';

    protected $description = 'Rappeler aux étudiants les projets à rendre bientôt ou en retard';

    public function handle(): int
    {
        $jour = now()->startOfDay();
        $base = fn () => Assignment::with('project.formation', 'student.user')->whereIn('status', Assignment::OPEN)
            ->whereHas('student', fn ($q) => $q->whereIn('id', Student::actifs()->select('students.id'))
                ->whereHas('user', fn ($u) => $u->where('status', 'actif')));
        $bientot = $base()->whereDate('due_on', '>=', $jour)->whereDate('due_on', '<=', $jour->copy()->addDays(self::AVANT))
            ->where('created_at', '<', $jour)->get()->reject(fn ($a) => $a->rappel_avant?->isSameDay($a->due_on));
        $retard = $base()->whereDate('due_on', '<', $jour)->whereDate('due_on', '>=', $jour->copy()->subDays(self::RETARD_MAX))
            ->get()->reject(fn ($a) => $a->rappel_retard?->isSameDay($a->due_on));

        $total = 0;
        foreach (['rappel_avant' => $bientot, 'rappel_retard' => $retard] as $colonne => $projets) {
            foreach ($projets as $a) {
                if ($a->student->isReadOnly()) {
                    continue;
                }
                $total++;
                $this->line($a->student->user->name.' — '.$a->project->title.' — '.mb_strtolower($a->dueText()));
                if ($this->option('dry-run')) {
                    continue;
                }
                $a->update([$colonne => $a->due_on]);   // noté avant l'envoi : jamais deux fois le même rappel
                rescue(fn () => $a->student->user->notify($this->avis($a, $colonne === 'rappel_retard')));
            }
        }
        $this->info($total.' rappel(s) de projet'.($this->option('dry-run') ? ' (test, rien envoyé)' : '').'.');

        return self::SUCCESS;
    }

    private function avis(Assignment $a, bool $retard): Avis
    {
        $date = $a->due_on->translatedFormat('j F');
        $quand = ['Pour aujourd\'hui' => 'aujourd’hui', 'Pour demain' => 'demain'][$a->dueText()] ?? 'le '.$date;

        return new Avis($retard ? 'Projet en retard' : 'Projet à rendre bientôt',
            '« '.$a->project->title.' » '.($retard ? 'était à rendre le '.$date.'. Déposez votre travail dès que possible.' : 'est à rendre '.$quand.'.'),
            route('etudiant.projet', $a), 'fa-clock', $retard ? 'bad' : 'warn', true, mailData: [
                'categorie' => 'VOTRE PARCOURS PÉDAGOGIQUE', 'libelleMiseEnAvant' => $retard ? 'PROJET EN RETARD' : 'PROJET À RENDRE', 'miseEnAvant' => $a->project->title,
                'details' => ['Formation' => $a->project->formation->name, 'Date limite de remise' => $a->due_on->translatedFormat('j F Y')],
                'actionLabel' => 'Ouvrir mon projet',
                'conseil' => 'Vous êtes bloqué ? Écrivez à votre formateur depuis la fiche du projet.',
            ]);
    }
}
