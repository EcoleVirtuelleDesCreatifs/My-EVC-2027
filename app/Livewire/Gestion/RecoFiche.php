<?php

namespace App\Livewire\Gestion;

use App\Livewire\Concerns\PorteeFormations;
use App\Livewire\Page;
use App\Models\AuditLog;
use App\Models\RecoEntry;
use App\Models\RecoProject;
use App\Notifications\Avis;
use App\Support\TexteRiche;

class RecoFiche extends Page
{
    use PorteeFormations;

    public RecoProject $project;

    public array $retours = [];

    public string $appreciation = 'Acquis';

    public string $evaluation = '';

    /** Le responsable ne répond pas : l'équipe évalue sans son avis. */
    public bool $sansAvis = false;

    public function mount(): void
    {
        $this->verifierFormation($this->project->formation_id);
        $this->appreciation = $this->project->manager_appreciation ?? $this->appreciation;
    }

    public function commenter(int $entryId): void
    {
        $e = RecoEntry::where('reco_project_id', $this->project->id)->findOrFail($entryId);
        $txt = trim($this->retours[$entryId] ?? '');
        if ($txt === '') {
            return;
        }
        $e->update(['feedback' => mb_substr($txt, 0, 2000), 'feedback_by' => auth()->id(), 'feedback_at' => now()]);
        unset($this->retours[$entryId]);
        $this->project->student->user->notify(new Avis('Retour sur votre RECO 60', auth()->user()->name.' a commenté « '.$e->action.' ».', route('etudiant.reco'), 'fa-comment', 'lav'));
        $this->toast('Commentaire envoyé à l\'étudiant.');
    }

    public function evaluer(): void
    {
        $this->project->refresh();
        abort_unless($this->project->status === 'rendu', 422);
        if ($this->project->reco_company_id && ! $this->project->manager_confirmed_at && ! $this->sansAvis) {
            $this->addError('evaluation', 'Le responsable de l\'entreprise n\'a pas encore donné son avis.');

            return;
        }
        $this->validate(['appreciation' => 'required|in:'.implode(',', RecoProject::APPRECIATIONS), 'evaluation' => TexteRiche::regles(3000, true, 10)], [], ['evaluation' => 'commentaire d\'évaluation']);
        $this->project->update(['status' => 'evalue', 'appreciation' => $this->appreciation, 'evaluation' => TexteRiche::nettoyer($this->evaluation, false), 'evaluated_by' => auth()->id(), 'evaluated_at' => now()]);
        $this->project->student->user->notify(new Avis('RECO 60 évalué', '« '.$this->project->name.' » : '.$this->appreciation.'.', route('etudiant.reco'), 'fa-award', 'ok', true));
        AuditLog::record('RECO 60 évalué', $this->project->name.' — '.$this->project->student->user->name);
        $this->toast('Évaluation enregistrée.');
    }

    public function rouvrir(): void
    {
        abort_unless($this->project->status === 'rendu', 422);
        $this->project->update(['status' => 'en_cours', 'submitted_at' => null, 'manager_appreciation' => null, 'manager_comment' => null, 'manager_confirmed_at' => null]);
        $this->project->student->user->notify(new Avis('RECO 60 à compléter', 'Votre formateur vous demande de compléter « '.$this->project->name.' » avant l\'évaluation.', route('etudiant.reco'), 'fa-rotate', 'warn', true));
        $this->toast('Le RECO 60 est rouvert : l\'étudiant peut le compléter.', 'info');
    }

    public function render()
    {
        $p = $this->project->load('student.user', 'formation', 'entries.feedbackAuthor', 'evaluator', 'company.pages', 'company.documents', 'tasks.page', 'attendances', 'reviews');

        return $this->page('livewire.gestion.reco-fiche', compact('p'), $p->name,
            $this->filAriane('<a href="'.gestion_route('reco').'" wire:navigate>RECO 60</a>').' <span class="sep">›</span> '.e($p->student->user->name));
    }
}
