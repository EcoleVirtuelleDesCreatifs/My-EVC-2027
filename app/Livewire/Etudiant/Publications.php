<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\Assignment;
use App\Models\Formation;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Livewire\WithFileUploads;

/**
 * Mes publications : l'étudiant choisit les travaux affichés dans son portfolio
 * et publie ses propres réalisations (images, documents, liens) sans validation de l'équipe.
 */
class Publications extends Page
{
    use WithFileUploads;

    public string $titre = '';

    public string $description = '';

    public string $liens = '';

    public array $fichiers = [];

    /** Aperçu admin : consultation des publications d'un étudiant donné, en lecture seule. */
    public ?int $cibleId = null;

    public function mount(?\App\Models\Student $student = null): void
    {
        if ($student) {
            abort_unless(auth()->user()->can('admin.etudiants'), 403);
            $this->cibleId = $student->id;
        }
    }

    private function cible(): \App\Models\Student
    {
        abort_if($this->cibleId && ! auth()->user()->can('admin.etudiants'), 403);

        return $this->cibleId ? \App\Models\Student::findOrFail($this->cibleId)->loadMissing('formations', 'user') : $this->student();
    }

    public function publier(): void
    {
        abort_if($this->cibleId, 403);
        $this->validate([
            'titre' => 'required|string|max:180',
            'description' => 'nullable|string|max:2000',
            'liens' => 'nullable|string|max:2000',
            'fichiers.*' => 'file|max:51200|mimes:pdf,jpg,jpeg,png,webp,gif,zip,rar,ai,psd,indd,eps,svg,doc,docx,xls,xlsx,ppt,pptx,mp4,mov',
        ], [], ['titre' => 'titre', 'fichiers.*' => 'fichier']);

        $links = collect(preg_split('/\s+/', trim($this->liens)))->filter(fn ($l) => filter_var($l, FILTER_VALIDATE_URL))->values();
        if (! $this->fichiers && $links->isEmpty()) {
            $this->addError('fichiers', 'Ajoutez au moins un fichier ou un lien.');

            return;
        }

        $s = $this->cible();
        $formation = $s->formations->first() ?? Formation::active()->first();
        abort_unless($formation, 422);

        DB::transaction(function () use ($s, $formation, $links) {
            $project = Project::create([
                'formation_id' => $formation->id, 'title' => trim($this->titre),
                'type' => 'Personnel', 'brief' => trim($this->description) ?: 'Réalisation personnelle publiée par l’étudiant.',
                'brief_format' => 'text', 'published' => 0,
            ]);
            $a = Assignment::create([
                'project_id' => $project->id, 'student_id' => $s->id, 'assigned_by' => null,
                'due_on' => now()->toDateString(), 'status' => 'valide', 'showcased' => true,
                'submitted_at' => now(), 'validated_at' => now(),
            ]);
            $sub = $a->submissions()->create(['message' => trim($this->description) ?: null, 'links' => $links->all() ?: null]);
            foreach ($this->fichiers as $file) {
                $sub->files()->create(['path' => $file->store('depots/'.$a->id, 'local'),
                    'original_name' => $file->getClientOriginalName(), 'size' => $file->getSize()]);
            }
            $a->log('depot', 'Réalisation personnelle publiée par l’étudiant.');
            $this->notifierEquipe($s, 'a publié une réalisation personnelle', '« '.$project->title.' »');
        });

        $this->reset('titre', 'description', 'liens', 'fichiers');
        $this->toast('Réalisation publiée dans votre portfolio.');
    }

    /** Affiche ou masque un travail du portfolio public. */
    public function basculer(int $assignmentId): void
    {
        abort_if($this->cibleId, 403);
        $a = $this->cible()->assignments()->whereKey($assignmentId)->firstOrFail();
        abort_unless($a->status === 'valide' || $a->project->type === 'Personnel', 403);
        $a->update(['showcased' => ! $a->showcased]);
        $this->toast($a->showcased ? 'Travail affiché dans votre portfolio.' : 'Travail masqué de votre portfolio.');
    }

    /** Supprime une réalisation personnelle (les travaux de formation ne sont pas supprimables). */
    public function supprimer(int $assignmentId): void
    {
        abort_if($this->cibleId, 403);
        $a = $this->cible()->assignments()->with('project', 'submissions')->whereKey($assignmentId)->firstOrFail();
        abort_unless($a->project->type === 'Personnel', 403);
        DB::transaction(function () use ($a) {
            $project = $a->project;
            $a->submissions->each(fn ($s) => $s->files()->delete());
            $a->submissions()->delete();
            $a->comments()->delete();
            $a->delete();
            $project->delete();
        });
        $this->notifierEquipe($this->cible(), 'a retiré une réalisation personnelle', '« '.$a->project->title.' »');
        $this->toast('Réalisation retirée de votre portfolio.');
    }

    /** Prévient l'équipe de chaque publication ou retrait dans le portfolio. */
    private function notifierEquipe($s, string $action, string $detail): void
    {
        \App\Models\User::permission('admin.etudiants')->where('status', 'actif')->get()->each->notify(
            new \App\Notifications\Avis('Publication de '.$s->name, $action.' '.$detail.' — visible dans son portfolio.',
                route('admin.portfolio', $s), 'fa-images', 'info', true, mailData: [
                    'categorie' => 'PUBLICATION ÉTUDIANTE', 'actionLabel' => 'Voir le portfolio',
                    'details' => ['Étudiant' => $s->name.' ('.$s->matricule.')', 'Publication' => $detail],
                ]));
    }

    public function retirerFichier(int $i): void
    {
        array_splice($this->fichiers, $i, 1);
    }

    public function render()
    {
        $works = $this->cible()->assignments()
            ->with(['project.formation', 'submissions.files'])
            ->whereHas('submissions')->orderByDesc('updated_at')->get()
            ->each(fn ($a) => $a->setAttribute('cover', $a->submissions->flatMap->files->first(fn ($f) => \App\Support\Portfolio::isImage($f))));

        return $this->page('livewire.etudiant.publications', [
            'perso' => $works->filter(fn ($a) => $a->project->type === 'Personnel')->values(),
            'valides' => $works->filter(fn ($a) => $a->project->type !== 'Personnel')->values(),
        ] + ['apercu' => (bool) $this->cibleId, 's' => $this->cible()],
            $this->cibleId ? 'Publications de '.$this->cible()->name : 'Mes publications',
            $this->cibleId ? 'Administration <span class="sep">›</span> <a href="'.route('admin.dossiers').'" wire:navigate>Dossiers et publications</a> <span class="sep">›</span> '.$this->cible()->matricule : 'Espace étudiant <span class="sep">›</span> Mes publications');
    }
}
