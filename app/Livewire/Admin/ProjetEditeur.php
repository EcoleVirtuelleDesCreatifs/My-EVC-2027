<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\Formation;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Support\ProjectBrief;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;

class ProjetEditeur extends Page
{
    use WithFileUploads;

    #[Locked]
    public ?int $projectId = null;

    public array $p = [];

    /** Réception d'un envoi ; les fichiers acceptés rejoignent aussitôt `fichiers`. */
    public array $nouveaux = [];

    /** Réception d'une image à placer dans le texte ; les images acceptées rejoignent aussitôt `images`. */
    public array $nouvellesImages = [];

    public array $images = [];

    /** Fichiers à joindre lors de l'enregistrement. */
    public array $fichiers = [];

    /** Identifiants des fichiers déjà joints à retirer lors de l'enregistrement. */
    public array $aRetirer = [];

    public function mount(?Project $project = null): void
    {
        abort_unless(auth()->user()->can('admin.projets'), 403);
        if ($project?->exists) {
            $this->projectId = $project->id;
            $this->p = $project->only(['formation_id', 'title', 'type', 'published']);
            $this->p['brief'] = $project->briefHtml();
        } else {
            $formation = Formation::whereKey(request()->integer('formation'))->value('id') ?? Formation::active()->value('id');
            $this->p = ['formation_id' => $formation, 'title' => '', 'type' => 'Projet', 'brief' => '', 'published' => false];
        }
    }

    private function regleFichier(): string
    {
        return 'file|max:'.(ProjectFile::MAX_MB * 1024).'|extensions:'.implode(',', ProjectFile::EXTENSIONS);
    }

    public function updatedNouveaux(): void
    {
        abort_unless(auth()->user()->can('admin.projets'), 403);
        $this->resetErrorBag('fichiers');
        $libres = ProjectFile::MAX_FILES - count($this->fichiers) - $this->fichiersConserves();
        foreach ($this->nouveaux as $file) {
            $name = $file->getClientOriginalName();
            $check = validator(['fichier' => $file], ['fichier' => $this->regleFichier()], [
                'fichier.max' => '« '.$name.' » dépasse '.ProjectFile::MAX_MB.' Mo.',
                'fichier.extensions' => '« '.$name.' » : ce format n’est pas accepté.',
            ]);
            if ($check->fails()) {
                $this->addError('fichiers', $check->errors()->first());
            } elseif ($libres-- <= 0) {
                $this->addError('fichiers', ProjectFile::MAX_FILES.' fichiers maximum par projet : « '.$name.' » n’a pas été joint.');
            } else {
                $this->fichiers[] = $file;
            }
        }
        $this->reset('nouveaux');
    }

    private function regleImage(): string
    {
        return 'file|max:'.(ProjectFile::IMAGE_MAX_MB * 1024).'|extensions:'.implode(',', ProjectFile::IMAGES).'|mimes:'.implode(',', ProjectFile::IMAGES);
    }

    public function updatedNouvellesImages(): void
    {
        abort_unless(auth()->user()->can('admin.projets'), 403);
        $this->resetErrorBag('images');
        foreach ($this->nouvellesImages as $file) {
            if (validator(['image' => $file], ['image' => $this->regleImage()])->fails()) {
                $this->addError('images', '« '.$file->getClientOriginalName().' » n’est pas une image valide (JPG, PNG, WebP ou GIF, '.ProjectFile::IMAGE_MAX_MB.' Mo max.) et ne sera pas enregistrée.');
            } else {
                $this->images[] = $file;
            }
        }
        $this->reset('nouvellesImages');
    }

    private function fichiersConserves(): int
    {
        return $this->projectId ? ProjectFile::where('project_id', $this->projectId)->where('inline', false)->whereNotIn('id', $this->aRetirer)->count() : 0;
    }

    public function retirerFichier(int $i): void
    {
        array_splice($this->fichiers, $i, 1);
    }

    /** Retire un fichier déjà joint, ou le conserve finalement : rien n'est supprimé avant l'enregistrement. */
    public function basculerRetrait(int $fileId): void
    {
        $this->aRetirer = in_array($fileId, $this->aRetirer, true) ? array_values(array_diff($this->aRetirer, [$fileId])) : [...$this->aRetirer, $fileId];
    }

    /** Renvoie vrai une fois le projet enregistré (l'éditeur lève alors l'alerte « modifications non enregistrées »). */
    public function enregistrer(): bool
    {
        abort_unless(auth()->user()->can('admin.projets'), 403);
        $data = $this->validate([
            'p.formation_id' => 'required|exists:formations,id', 'p.title' => 'required|string|max:150',
            'p.type' => 'required|string|max:60', 'p.brief' => 'required|string|max:100000', 'p.published' => 'required|boolean',
        ], [], ['p.title' => 'titre', 'p.type' => 'type', 'p.brief' => 'consignes', 'p.formation_id' => 'formation'])['p'];
        $this->validate(['fichiers.*' => $this->regleFichier(), 'images.*' => $this->regleImage(), 'aRetirer.*' => 'integer'], [], ['fichiers.*' => 'fichier', 'images.*' => 'image']);
        if (count($this->fichiers) + $this->fichiersConserves() > ProjectFile::MAX_FILES) {
            throw ValidationException::withMessages(['fichiers' => ProjectFile::MAX_FILES.' fichiers maximum par projet.']);
        }
        $data['brief'] = ProjectBrief::withoutEmptyRows(ProjectBrief::sanitize($data['brief']));
        $text = ProjectBrief::text($data['brief']);
        if ($text === '' || mb_strlen($text) > 20000) {
            throw ValidationException::withMessages(['p.brief' => 'Renseignez des consignes entre 1 et 20 000 caractères de texte.']);
        }
        $data['brief_format'] = 'html';
        $stored = [];
        try {
            $removed = DB::transaction(function () use ($data, &$stored) {
                $project = $this->projectId ? Project::lockForUpdate()->findOrFail($this->projectId) : new Project();
                if ($project->exists && (int) $data['formation_id'] !== $project->formation_id && $project->assignments()->exists()) {
                    throw ValidationException::withMessages(['p.formation_id' => 'La formation ne peut plus être changée après attribution du projet.']);
                }
                $project->fill($data)->save();
                $remove = $project->files()->whereIn('id', $this->aRetirer)->get();
                $project->files()->whereIn('id', $remove->pluck('id'))->delete();
                $store = function ($file, bool $inline) use ($project, &$stored): ProjectFile {
                    $name = $file->getClientOriginalName();
                    $size = $file->getSize();
                    $path = $file->storeAs('projets/'.$project->id, str()->uuid().'.'.strtolower($file->getClientOriginalExtension()), 'local');
                    if (! $path) {
                        throw ValidationException::withMessages(['fichiers' => 'Le stockage de « '.$name.' » a échoué. Réessayez ou contactez l’administration.']);
                    }
                    $stored[] = $path;

                    return ProjectFile::create(['project_id' => $project->id, 'path' => $path, 'original_name' => $name, 'size' => $size, 'inline' => $inline]);
                };
                foreach ($this->fichiers as $file) {
                    $store($file, false);
                }
                $remove = $remove->concat($this->enregistrerImages($project, $store));
                AuditLog::record($this->projectId ? 'Projet modifié' : 'Projet créé', $project->title);

                return $remove->pluck('path')->all();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);
            throw $e;
        }
        Storage::disk('local')->delete($removed);
        session()->flash('toast', $this->projectId ? 'Projet modifié.' : 'Projet créé.');
        $this->redirectRoute('admin.projets', ['onglet' => 'catalogue', 'formation' => $data['formation_id']], navigate: true);

        return true;
    }

    /** Enregistre les images présentes dans le texte et renvoie celles qui n'y sont plus. */
    private function enregistrerImages(Project $project, callable $store): \Illuminate\Support\Collection
    {
        $known = $project->images()->get()->keyBy('id');
        $pending = collect($this->images)->keyBy(fn ($file) => $file->getFilename());
        $used = [];
        $brief = ProjectBrief::mapImages($project->brief, function (string $src) use ($known, $pending, $store, &$used) {
            if ($id = ProjectBrief::imageId($src)) {
                return $known->has($id) ? ProjectBrief::imageUrl($used[$src] = $id) : null;
            }
            $file = $pending->get(rawurldecode(substr($src, strlen(ProjectBrief::TEMP_IMAGE))));

            return $file ? ProjectBrief::imageUrl($used[$src] ??= $store($file, true)->id) : null;
        });
        $project->update(['brief' => $brief]);
        $unused = $known->except(array_values($used));
        ProjectFile::whereKey($unused->modelKeys())->delete();

        return $unused->values();
    }

    public function render()
    {
        $assigned = $this->projectId ? Project::findOrFail($this->projectId)->assignments()->count() : 0;

        return $this->page('livewire.admin.projet-editeur', ['formations' => Formation::orderBy('name')->get(), 'assigned' => $assigned,
            'joints' => $this->projectId ? ProjectFile::where('project_id', $this->projectId)->where('inline', false)->orderBy('id')->get() : collect()],
            $this->projectId ? 'Modifier le projet' : 'Nouveau projet', 'Administration <span class="sep">›</span> Projets <span class="sep">›</span> Éditeur');
    }
}
