<?php

namespace App\Livewire\Entreprise;

use App\Livewire\Concerns\EntrepriseCourante;
use App\Livewire\Page;
use App\Support\TexteRiche;
use Livewire\Attributes\Locked;

/** Espace entreprise : le responsable donne les tâches, confirme et note le travail, confirme les présences. */
class Accueil extends Page
{
    use EntrepriseCourante;

    /** Tâche ouverte dans le formulaire : id, 0 = nouvelle, null = fermé. */
    #[Locked]
    public ?int $edition = null;

    public array $t = [];

    /** Tâche renvoyée à l'étudiant. */
    #[Locked]
    public ?int $reprise = null;

    public string $remarque = '';

    public array $jour = ['day' => '', 'status' => 'absent'];

    /** Tâche à confirmer et sa note (1 à 5, facultative). */
    #[Locked]
    public ?int $confirmation = null;

    public int $note = 0;

    public function mount(): void
    {
        $this->company()->forceFill(['last_access_at' => now()])->saveQuietly();
        $this->jour['day'] = now()->toDateString();
    }

    /* ---------- Tâches ---------- */

    public function nouvelleTache(): void
    {
        $this->projet();
        $this->resetErrorBag();
        $this->t = ['title' => '', 'details' => '', 'reco_page_id' => '', 'due_on' => ''];
        $this->edition = 0;
    }

    public function modifierTache(int $id): void
    {
        $task = $this->projet()->tasks()->whereIn('status', ['a_faire', 'en_cours'])->findOrFail($id);
        $this->resetErrorBag();
        $this->t = ['title' => $task->title, 'details' => TexteRiche::nettoyer($task->details), 'reco_page_id' => (string) $task->reco_page_id, 'due_on' => (string) $task->due_on?->toDateString()];
        $this->edition = $task->id;
    }

    public function enregistrerTache(): void
    {
        abort_if($this->edition === null, 422);
        $p = $this->projet();
        $pages = $p->company->pages->pluck('id')->implode(',');
        $this->validate(['t.title' => 'required|string|max:200', 't.details' => TexteRiche::regles(3000), 't.reco_page_id' => 'nullable|in:'.$pages,
            't.due_on' => 'nullable|date|after_or_equal:'.$p->started_on->toDateString().'|before_or_equal:'.$p->endsOn()->addDays(30)->toDateString()],
            [], ['t.title' => 'tâche', 't.due_on' => 'échéance', 't.reco_page_id' => 'page']);
        $data = ['title' => trim($this->t['title']), 'details' => TexteRiche::nettoyer($this->t['details'], false) ?: null, 'reco_page_id' => $this->t['reco_page_id'] ?: null, 'due_on' => $this->t['due_on'] ?: null];
        if ($this->edition) {
            $p->tasks()->whereIn('status', ['a_faire', 'en_cours'])->findOrFail($this->edition)->update($data);
            $this->prevenir($p, 'Tâche modifiée', '« '.$data['title'].' » a été mise à jour par '.$p->company->manager_name.'.');
        } else {
            $p->tasks()->create($data);
            $this->prevenir($p, 'Nouvelle tâche RECO 60', $p->company->manager_name.' vous confie : « '.$data['title'].' ».');
        }
        $this->toast($this->edition ? 'Tâche modifiée.' : 'Tâche envoyée à l\'étudiant.');
        $this->closeModal();
    }

    public function supprimerTache(int $id): void
    {
        $this->projet()->tasks()->where('status', 'a_faire')->findOrFail($id)->delete();
        $this->toast('Tâche supprimée.');
    }

    public function ouvrirConfirmation(int $id): void
    {
        $this->confirmation = $this->projet(false)->tasks()->where('status', 'a_confirmer')->findOrFail($id)->id;
        $this->note = 0;
        $this->remarque = '';
        $this->resetErrorBag();
    }

    public function confirmerTache(): void
    {
        $p = $this->projet(false);
        $task = $p->tasks()->where('status', 'a_confirmer')->findOrFail($this->confirmation);
        $this->validate(['note' => 'integer|min:0|max:5', 'remarque' => TexteRiche::regles(2000)]);
        $task->update(['status' => 'termine', 'confirmed_at' => now(), 'rating' => $this->note ?: null, 'manager_comment' => TexteRiche::nettoyer($this->remarque, false) ?: null]);
        $this->prevenir($p, 'Tâche confirmée', $p->company->manager_name.' a confirmé « '.$task->title.' »'.($this->note ? ' : '.$this->note.' sur 5' : '').'.', 'ok');
        $this->toast('Travail confirmé.');
        $this->closeModal();
    }

    public function demanderReprise(int $id): void
    {
        $this->resetErrorBag();
        $this->reprise = $this->projet()->tasks()->where('status', 'a_confirmer')->findOrFail($id)->id;
        $this->remarque = '';
    }

    public function renvoyer(): void
    {
        $this->validate(['remarque' => TexteRiche::regles(2000, true, 3)], [], ['remarque' => 'remarque']);
        $p = $this->projet();
        $task = $p->tasks()->where('status', 'a_confirmer')->findOrFail($this->reprise);
        $task->update(['status' => 'en_cours', 'manager_comment' => TexteRiche::nettoyer($this->remarque, false)]);
        $this->prevenir($p, 'Tâche à reprendre', '« '.$task->title.' » : '.TexteRiche::texte($this->remarque), 'warn', true);
        $this->toast('La tâche est renvoyée à l\'étudiant.', 'info');
        $this->closeModal();
    }

    /* ---------- Présences et journal ---------- */

    public function confirmerJour(int $id, string $status): void
    {
        abort_unless(in_array($status, ['present', 'retard', 'absent'], true), 422);
        $this->projet(false)->attendances()->findOrFail($id)->update(['status' => $status, 'confirmed_at' => now()]);
        $this->toast('Présence enregistrée.');
    }

    public function confirmerTousLesJours(): void
    {
        $this->projet(false)->attendances()->whereNull('confirmed_at')->update(['confirmed_at' => now()]);
        $this->toast('Toutes les présences sont confirmées.');
    }

    /** Ajoute ou corrige un jour que l'étudiant n'a pas pointé. */
    public function noterJour(): void
    {
        $p = $this->projet();
        $this->validate(['jour.day' => 'required|date|before_or_equal:today|after_or_equal:'.$p->started_on->toDateString(), 'jour.status' => 'required|in:present,retard,absent'],
            [], ['jour.day' => 'jour', 'jour.status' => 'présence']);
        $p->attendances()->updateOrCreate(['day' => \Illuminate\Support\Carbon::parse($this->jour['day'])->toDateString()], ['status' => $this->jour['status'], 'confirmed_at' => now()]);
        $this->toast('Présence enregistrée.');
    }

    public function confirmerActivite(int $id): void
    {
        $this->projet(false)->entries()->findOrFail($id)->update(['confirmed_at' => now()]);
        $this->toast('Activité confirmée.');
    }

    public function closeModal(): void
    {
        $this->edition = $this->reprise = $this->confirmation = null;
    }

    public function render()
    {
        $co = $this->company()->load('pages');
        $p = $co->current?->load('student.user', 'formation', 'tasks.page', 'attendances', 'entries', 'reviews');

        return $this->page('livewire.entreprise.accueil', compact('co', 'p'), 'Mon étudiant', 'Espace entreprise <span class="sep">›</span> '.e($co->name));
    }
}
