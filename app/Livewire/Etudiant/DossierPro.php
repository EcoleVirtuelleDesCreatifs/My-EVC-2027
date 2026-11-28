<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\User;
use App\Notifications\Avis;
use Illuminate\Support\Facades\Storage;
use Livewire\WithFileUploads;

/**
 * Mon dossier pro : CV, lettre de motivation et biographie.
 * L'équipe peut consulter ces pièces depuis la fiche étudiant.
 */
class DossierPro extends Page
{
    use WithFileUploads;

    public $cv;

    public $lm;

    public string $bio = '';

    /** Aperçu admin : l'équipe consulte le dossier d'un étudiant donné, en lecture seule. */
    public ?int $cibleId = null;

    public function mount(?\App\Models\Student $student = null): void
    {
        if ($student) {
            abort_unless(auth()->user()->can('admin.etudiants'), 403);
            $this->cibleId = $student->id;
        }
        $this->bio = (string) $this->cible()->biography;
    }

    private function cible(): \App\Models\Student
    {
        abort_if($this->cibleId && ! auth()->user()->can('admin.etudiants'), 403);

        return $this->cibleId ? \App\Models\Student::findOrFail($this->cibleId)->loadMissing('formations', 'user') : $this->student();
    }

    public function deposerCv(): void
    {
        abort_if($this->cibleId, 403);
        $this->validate(['cv' => 'required|file|max:10240|mimes:pdf,doc,docx,odt'], [], ['cv' => 'CV']);
        $this->storeDoc('cv');
        $this->toast('CV enregistré.');
    }

    public function deposerLm(): void
    {
        abort_if($this->cibleId, 403);
        $this->validate(['lm' => 'required|file|max:10240|mimes:pdf,doc,docx,odt'], [], ['lm' => 'lettre de motivation']);
        $this->storeDoc('lm');
        $this->toast('Lettre de motivation enregistrée.');
    }

    private function storeDoc(string $kind): void
    {
        $s = $this->cible();
        $file = $this->{$kind};
        $old = $kind === 'cv' ? $s->cv_path : $s->lm_path;
        if ($old) {
            Storage::disk('local')->delete($old);
        }
        $path = $file->store('dossier/'.$s->id, 'local');
        $s->update([$kind.'_path' => $path, $kind.'_name' => $file->getClientOriginalName()]);
        \App\Models\AuditLog::record('Dossier étudiant : '.($kind === 'cv' ? 'CV déposé' : 'lettre de motivation déposée'), $s->matricule);
        $this->notifierEquipe($s, $kind === 'cv' ? 'CV mis à jour' : 'Lettre de motivation mise à jour');
        $this->reset($kind);
    }

    public function retirer(string $kind): void
    {
        abort_if($this->cibleId, 403);
        abort_unless(in_array($kind, ['cv', 'lm'], true), 404);
        $s = $this->cible();
        $path = $kind === 'cv' ? $s->cv_path : $s->lm_path;
        if ($path) {
            Storage::disk('local')->delete($path);
        }
        $s->update([$kind.'_path' => null, $kind.'_name' => null]);
        $this->notifierEquipe($s, ($kind === 'cv' ? 'CV' : 'Lettre de motivation').' retiré');
        $this->toast(($kind === 'cv' ? 'CV' : 'Lettre de motivation').' retiré.');
    }

    public function enregistrerBio(): void
    {
        abort_if($this->cibleId, 403);
        $this->validate(['bio' => 'nullable|string|max:3000']);
        $s = $this->cible();
        $s->update(['biography' => trim($this->bio) ?: null]);
        $this->notifierEquipe($s, 'Biographie mise à jour');
        $this->toast('Biographie enregistrée.');
    }

    /** Prévient l'équipe pédagogique et administrative de chaque évolution du dossier. */
    private function notifierEquipe($s, string $action): void
    {
        User::permission('admin.etudiants')->where('status', 'actif')->get()->each->notify(
            new Avis('Dossier pro de '.$s->name, $action.' — à consulter dans la fiche étudiant.',
                route('admin.etudiant', $s), 'fa-folder-open', 'info', true, mailData: [
                    'categorie' => 'DOSSIER PROFESSIONNEL', 'actionLabel' => 'Voir la fiche étudiant',
                    'details' => ['Étudiant' => $s->name.' ('.$s->matricule.')', 'Mise à jour' => $action],
                ]));
    }

    public function render()
    {
        return $this->page('livewire.etudiant.dossier-pro', ['s' => $this->cible()->fresh(), 'apercu' => (bool) $this->cibleId],
            $this->cibleId ? 'Dossier pro de '.$this->cible()->name : 'Mon dossier pro',
            $this->cibleId ? 'Administration <span class="sep">›</span> <a href="'.route('admin.dossiers').'" wire:navigate>Dossiers et publications</a> <span class="sep">›</span> '.$this->cible()->matricule : 'Espace étudiant <span class="sep">›</span> Mon dossier pro');
    }
}
