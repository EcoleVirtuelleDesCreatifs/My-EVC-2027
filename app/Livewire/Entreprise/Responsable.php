<?php

namespace App\Livewire\Entreprise;

use App\Models\AuditLog;
use App\Models\RecoCompany;
use App\Models\RecoProject;
use App\Models\Trainer;
use App\Models\User;
use App\Notifications\Avis;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Espace du responsable d'entreprise (RECO 60), ouvert par un lien privé.
 * Il donne les tâches, confirme le travail et les présences, puis donne son avis final.
 * Le lien est revérifié à chaque action : coupé par l'administration, il cesse aussitôt de fonctionner.
 */
#[Layout('layouts.entreprise')]
class Responsable extends Component
{
    #[Locked]
    public string $token;

    /** Tâche ouverte dans le formulaire : id, 0 = nouvelle, null = fermé. */
    #[Locked]
    public ?int $edition = null;

    public array $t = [];

    /** Tâche renvoyée à l'étudiant. */
    #[Locked]
    public ?int $reprise = null;

    public string $remarque = '';

    public array $jour = ['day' => '', 'status' => 'absent'];

    public string $appreciation = '';

    public string $avis = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->company()->forceFill(['last_access_at' => now()])->save();
        $this->jour['day'] = now()->toDateString();
    }

    private function company(): RecoCompany
    {
        return RecoCompany::parJeton($this->token) ?? abort(404);
    }

    private function projet(bool $modifiable = true): RecoProject
    {
        $p = $this->company()->current;
        abort_unless($p && (! $modifiable || $p->status === 'en_cours'), 422, 'Ce RECO 60 n\'est plus modifiable.');

        return $p;
    }

    private function prevenir(RecoProject $p, string $titre, string $texte, string $ton = 'info', bool $mail = false): void
    {
        $p->student->user->notify(new Avis($titre, $texte, route('etudiant.reco'), 'fa-building', $ton, $mail));
    }

    private function toast(string $message, string $kind = 'ok'): void
    {
        $this->dispatch('toast', message: $message, kind: $kind);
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
        $this->t = ['title' => $task->title, 'details' => (string) $task->details, 'reco_page_id' => (string) $task->reco_page_id, 'due_on' => (string) $task->due_on?->toDateString()];
        $this->edition = $task->id;
    }

    public function enregistrerTache(): void
    {
        abort_if($this->edition === null, 422);
        $p = $this->projet();
        $pages = $p->company->pages->pluck('id')->implode(',');
        $this->validate(['t.title' => 'required|string|max:200', 't.details' => 'nullable|string|max:3000', 't.reco_page_id' => 'nullable|in:'.$pages,
            't.due_on' => 'nullable|date|after_or_equal:'.$p->started_on->toDateString().'|before_or_equal:'.$p->endsOn()->addDays(30)->toDateString()],
            [], ['t.title' => 'tâche', 't.due_on' => 'échéance', 't.reco_page_id' => 'page']);
        $data = ['title' => trim($this->t['title']), 'details' => trim((string) $this->t['details']) ?: null, 'reco_page_id' => $this->t['reco_page_id'] ?: null, 'due_on' => $this->t['due_on'] ?: null];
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

    public function confirmerTache(int $id): void
    {
        $p = $this->projet(false);
        $task = $p->tasks()->where('status', 'a_confirmer')->findOrFail($id);
        $task->update(['status' => 'termine', 'confirmed_at' => now(), 'manager_comment' => null]);
        $this->prevenir($p, 'Tâche confirmée', $p->company->manager_name.' a confirmé « '.$task->title.' ».', 'ok');
        $this->toast('Travail confirmé.');
    }

    public function demanderReprise(int $id): void
    {
        $this->resetErrorBag();
        $this->reprise = $this->projet()->tasks()->where('status', 'a_confirmer')->findOrFail($id)->id;
        $this->remarque = '';
    }

    public function renvoyer(): void
    {
        $this->validate(['remarque' => 'required|string|min:3|max:2000'], [], ['remarque' => 'remarque']);
        $p = $this->projet();
        $task = $p->tasks()->where('status', 'a_confirmer')->findOrFail($this->reprise);
        $task->update(['status' => 'en_cours', 'manager_comment' => trim($this->remarque)]);
        $this->prevenir($p, 'Tâche à reprendre', '« '.$task->title.' » : '.trim($this->remarque), 'warn', true);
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

    /* ---------- Avis final ---------- */

    public function donnerAvis(): void
    {
        $p = $this->projet(false);
        abort_unless($p->status === 'rendu' && ! $p->manager_confirmed_at, 422);
        $this->validate(['appreciation' => 'required|in:'.implode(',', RecoProject::APPRECIATIONS), 'avis' => 'required|string|min:10|max:3000'], [], ['appreciation' => 'appréciation', 'avis' => 'commentaire']);
        $p->update(['manager_appreciation' => $this->appreciation, 'manager_comment' => trim($this->avis), 'manager_confirmed_at' => now()]);
        $this->prevenir($p, 'Avis de votre responsable', $p->company->manager_name.' a donné son avis final : '.$this->appreciation.'.', 'ok');
        $equipe = User::permission('admin.reco')->get()->merge(User::whereIn('id', Trainer::where('formation_id', $p->formation_id)->pluck('user_id'))->get())->unique('id');
        $equipe->each(fn (User $u) => $u->notify(new Avis('RECO 60 à valider', $p->company->name.' a donné son avis sur '.$p->student->user->name.' : '.$this->appreciation.'.',
            route($u->space() === 'formateur' ? 'formateur.reco.fiche' : 'admin.reco.fiche', $p), 'fa-award', 'info')));
        AuditLog::record('RECO 60 : avis du responsable', $p->company->name.' — '.$p->student->user->name.' — '.$this->appreciation);
        $this->toast('Merci ! Votre avis est transmis à l\'École Virtuelle des Créatifs.');
    }

    public function closeModal(): void
    {
        $this->edition = $this->reprise = null;
    }

    public function render()
    {
        $co = $this->company()->load('pages');
        $p = $co->current?->load('student.user', 'formation', 'tasks.page', 'attendances', 'entries');

        return view('livewire.entreprise.responsable', compact('co', 'p'))->layoutData(['title' => $co->name]);
    }
}
