<?php

namespace App\Console\Commands;

use App\Models\Assignment;
use App\Models\Student;
use App\Notifications\Avis;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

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
            // Un seul e-mail par étudiant, même s'il a plusieurs projets concernés
            foreach ($projets->reject(fn ($a) => $a->student->isReadOnly())->sortBy('due_on')->groupBy('student_id') as $lot) {
                $total++;
                $eleve = $lot->first()->student->user;
                $this->line($eleve->name.' — '.$lot->map(fn ($a) => $a->project->title.' ('.mb_strtolower($a->dueText()).')')->implode(', '));
                if ($this->option('dry-run')) {
                    continue;
                }
                $lot->each(fn ($a) => $a->update([$colonne => $a->due_on]));   // noté avant l'envoi : jamais deux fois le même rappel
                $retardataire = $colonne === 'rappel_retard';
                rescue(fn () => $eleve->notify($lot->count() > 1 ? $this->avisGroupe($lot, $retardataire) : $this->avis($lot->first(), $retardataire)));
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

    private function avisGroupe(Collection $lot, bool $retard): Avis
    {
        $n = $lot->count();

        return new Avis($retard ? $n.' projets en retard' : $n.' projets à rendre bientôt',
            ($retard ? 'La date limite est dépassée pour ' : 'La date limite approche pour ').$n.' projets : '.$lot->map(fn ($a) => '« '.$a->project->title.' »')->implode(', ').'.',
            route('etudiant.projets'), 'fa-clock', $retard ? 'bad' : 'warn', true, mailData: [
                'categorie' => 'VOTRE PARCOURS PÉDAGOGIQUE',
                'introduction' => $retard ? 'La date limite est dépassée pour les projets ci-dessous. Déposez vos travaux dès que possible.' : 'Voici les projets à rendre bientôt.',
                'details' => $lot->mapWithKeys(fn ($a) => [$a->project->title => $a->due_on->translatedFormat('j F Y')])->all(),
                'actionLabel' => 'Ouvrir mes projets', 'conseil' => 'Vous êtes bloqué ? Écrivez à votre formateur depuis la fiche du projet.',
            ]);
    }
}
