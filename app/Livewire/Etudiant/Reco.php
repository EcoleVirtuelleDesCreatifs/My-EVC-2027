<?php

namespace App\Livewire\Etudiant;

use App\Livewire\Page;
use App\Models\RecoProject;
use App\Models\Trainer;
use App\Models\User;
use App\Notifications\Avis;
use App\Support\TexteRiche;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;

/** RECO 60 : 60 jours dans l'entreprise attribuée par l'administration (CM, GIA). */
class Reco extends Page
{
    use WithFileUploads;

    #[Url(as: 'formation', except: '')]
    public string $code = '';

    /** Tâche à rendre, ouverte dans la fenêtre. */
    #[Locked]
    public ?int $tache = null;

    public array $t = [];

    /** Nombre d'abonnés saisi par page : [page_id => valeur]. */
    public array $abonnes = [];

    public bool $journal = false;

    public array $e = [];

    public $preuve;

    public bool $editKpi = false;

    public array $kpis = [];

    public $rapport;

    /** Le RECO 60 reste fermé tant que l'administration n'a pas attribué d'entreprise. */
    public function mount(): void
    {
        if ($this->formationsReco()->isEmpty()) {
            session()->flash('toast', 'Le RECO 60 s\'ouvrira dès que l\'administration vous aura attribué une entreprise.');
            $this->redirectRoute('etudiant.accueil');
        }
    }

    private function formationsReco()
    {
        return $this->student()->formations->whereIn('id', RecoProject::ouvertsPour($this->student()->id))->values();
    }

    private function formation()
    {
        $fs = $this->formationsReco();

        return $fs->firstWhere('code', $this->code) ?? $fs->first();
    }

    private function projet(): ?RecoProject
    {
        $f = $this->formation();

        return $f ? RecoProject::pour($this->student()->id, $f->id) : null;
    }

    /* ---------- Pointage et tâches données par le responsable ---------- */

    public function pointer(): void
    {
        $p = $this->projetModifiable();
        abort_unless($p->reco_company_id && $p->started_on->lte(now()), 422, 'Votre RECO 60 n\'a pas encore commencé.');
        $a = $p->attendances()->firstOrCreate(['day' => now()->toDateString()], ['status' => 'present', 'checked_at' => now()]);
        $this->toast($a->wasRecentlyCreated ? 'Journée pointée. Votre responsable va la confirmer.' : 'Cette journée est déjà pointée.', $a->wasRecentlyCreated ? 'ok' : 'info');
    }

    public function commencer(int $id): void
    {
        $this->projetModifiable()->tasks()->where('status', 'a_faire')->findOrFail($id)->update(['status' => 'en_cours']);
    }

    public function ouvrirTache(int $id): void
    {
        $t = $this->projetModifiable()->tasks()->whereIn('status', ['a_faire', 'en_cours'])->findOrFail($id);
        $this->resetErrorBag();
        $this->reset('preuve');
        $this->t = ['note' => TexteRiche::nettoyer($t->student_note), 'link' => (string) $t->link];
        $this->tache = $t->id;
    }

    public function rendreTache(): void
    {
        $t = $this->projetModifiable()->tasks()->whereIn('status', ['a_faire', 'en_cours'])->findOrFail($this->tache);
        $this->validate(['t.note' => TexteRiche::regles(3000, true), 't.link' => 'nullable|url:http,https|max:500', 'preuve' => 'nullable|file|max:20480'],
            [], ['t.note' => 'travail réalisé', 't.link' => 'lien', 'preuve' => 'preuve']);
        $data = ['status' => 'a_confirmer', 'student_note' => TexteRiche::nettoyer($this->t['note'], false), 'link' => $this->t['link'] ?: null, 'submitted_at' => now()];
        if ($this->preuve) {
            $data += ['file_path' => $this->preuve->store('reco/'.$t->reco_project_id, 'local'), 'file_name' => $this->preuve->getClientOriginalName()];
        }
        $t->update($data);
        $this->reset('preuve');
        $this->closeModal();
        $t->project->company?->user?->notify(new Avis('Travail à confirmer', $this->student()->name.' a rendu « '.$t->title.' ».', route('entreprise.accueil'), 'fa-user-check', 'warn', true));
        $this->toast('Travail envoyé. Votre responsable doit le confirmer.');
    }

    public function enregistrerAbonnes(int $pageId): void
    {
        $this->validate(['abonnes.'.$pageId => 'required|integer|min:0|max:2000000000'], [], ['abonnes.'.$pageId => 'nombre d\'abonnés']);
        $page = $this->projetModifiable()->company?->pages()->findOrFail($pageId) ?? abort(422);
        $page->update(['followers_now' => (int) $this->abonnes[$pageId], 'followers_at' => now()]);
        unset($this->abonnes[$pageId]);
        $this->toast('Abonnés mis à jour.');
    }

    public function basculerEtape(int $i): void
    {
        $p = $this->projetModifiable();
        $steps = $p->steps;
        $steps[$i]['done'] = ! ($steps[$i]['done'] ?? false);
        $p->update(['steps' => $steps]);
    }

    public function ouvrirJournal(): void
    {
        $this->projetModifiable();
        $this->e = ['entry_date' => now()->toDateString(), 'action' => '', 'result' => '', 'hours' => 1, 'link' => ''];
        $this->reset('preuve');
        $this->resetErrorBag();
        $this->journal = true;
    }

    public function ajouterEntree(): void
    {
        $p = $this->projetModifiable();
        $this->validate(['e.entry_date' => 'required|date|before_or_equal:today|after_or_equal:'.$p->started_on->toDateString(), 'e.action' => 'required|string|max:200',
            'e.result' => TexteRiche::regles(2000), 'e.hours' => 'required|numeric|min:0|max:24', 'e.link' => 'nullable|url|max:255', 'preuve' => 'nullable|file|max:20480'],
            [], ['e.action' => 'action menée', 'e.entry_date' => 'date', 'e.link' => 'lien', 'preuve' => 'preuve']);
        $p->entries()->create(['result' => TexteRiche::nettoyer($this->e['result'] ?? '', false) ?: null] + $this->e + ['file_path' => $this->preuve?->store('reco/'.$p->id, 'local'), 'file_name' => $this->preuve?->getClientOriginalName()]);
        $this->journal = false;
        $this->toast('Activité ajoutée au journal.');
    }

    public function ouvrirKpi(): void
    {
        $this->kpis = $this->projetModifiable()->kpis ?: [['l' => '', 'v' => '']];
        $this->editKpi = true;
    }

    public function ajouterKpi(): void
    {
        $this->kpis[] = ['l' => '', 'v' => ''];
    }

    public function enregistrerKpi(): void
    {
        $this->validate(['kpis.*.l' => 'required|string|max:40', 'kpis.*.v' => 'required|string|max:30'], [], ['kpis.*.l' => 'indicateur', 'kpis.*.v' => 'valeur']);
        $this->projetModifiable()->update(['kpis' => array_values($this->kpis)]);
        $this->editKpi = false;
        $this->toast('Indicateurs mis à jour.');
    }

    public function rendreRapport(): void
    {
        $p = $this->projetModifiable();
        $this->validate(['rapport' => 'required|file|max:20480|mimes:pdf,doc,docx,ppt,pptx'], [], ['rapport' => 'rapport final']);
        $p->update(['report_path' => $this->rapport->store('reco/'.$p->id, 'local'), 'report_name' => $this->rapport->getClientOriginalName(), 'status' => 'rendu', 'submitted_at' => now(),
            'steps' => collect($p->steps)->map(fn ($s) => array_merge($s, ['done' => true]))->all()]);
        $this->reset('rapport');
        $this->notifierFormateurs($p->formation_id, 'Rapport RECO 60 rendu', $this->student()->name.' a rendu le rapport final de « '.$p->name.' ».');
        $p->company?->user?->notify(new Avis('Rapport final à évaluer', $this->student()->name.' a rendu son rapport final. Votre évaluation compte pour son certificat.', route('entreprise.evaluation'), 'fa-star', 'warn', true));
        $this->toast('Rapport final rendu. Votre responsable va vous évaluer.');
    }

    public function closeModal(): void
    {
        $this->journal = $this->editKpi = false;
        $this->tache = null;
    }

    private function projetModifiable(): RecoProject
    {
        $p = $this->projet();
        abort_unless($p && $p->status === 'en_cours', 422, 'Ce RECO 60 n\'est plus modifiable.');

        return $p;
    }

    private function notifierFormateurs(int $formationId, string $title, string $body): void
    {
        User::whereIn('id', Trainer::where('formation_id', $formationId)->pluck('user_id'))->get()
            ->each->notify(new Avis($title, $body, route('formateur.reco'), 'fa-hourglass-half', 'info'));
    }

    /** La seule chose à faire maintenant, dans l'ordre d'urgence. */
    private function prochaine(RecoProject $p): array
    {
        $co = $p->company;
        $resp = $co?->manager_name ?: 'votre responsable';
        if ($p->status === 'evalue') {
            return ['k' => 'RECO 60 terminée', 't' => 'Appréciation : '.($p->appreciation ?: 'validée'), 's' => 'Votre évaluation est dans l\'onglet Rapport.', 'vue' => 'rapport', 'l' => 'Voir mon évaluation', 'ic' => 'fa-award'];
        }
        if ($p->status === 'rendu') {
            return ['k' => 'Rapport rendu', 't' => $co && ! $p->manager_confirmed_at ? 'En attente de l\'avis de '.$resp : 'En attente de la validation de l\'EVC', 's' => 'Vous n\'avez plus rien à faire. Vous serez prévenu dès que l\'évaluation est prête.'];
        }
        if ($p->started_on->isFuture()) {
            return ['k' => 'Bientôt', 't' => 'Votre RECO 60 commence le '.$p->started_on->translatedFormat('j F'), 's' => 'En attendant, découvrez votre entreprise et présentez-vous à '.$resp.'.', 'vue' => 'entreprise', 'l' => 'Découvrir mon entreprise', 'ic' => 'fa-store'];
        }
        $ouvertes = $p->tasks->whereIn('status', ['a_faire', 'en_cours']);
        if ($co && ! $p->attendances->contains(fn ($a) => $a->day->isToday())) {
            $n = $ouvertes->count();

            return ['k' => 'À faire maintenant', 't' => 'Pointez votre journée', 's' => ucfirst(now()->translatedFormat('l j F')).'. '.($n ? 'Ensuite, '.$n.' tâche'.($n > 1 ? 's vous attendent' : ' vous attend').'.' : $resp.' confirmera votre présence.'), 'wire' => 'pointer', 'l' => 'Pointer ma journée', 'ic' => 'fa-fingerprint'];
        }
        $rendre = fn ($t, $k, $s) => ['k' => $k, 't' => $t->title, 's' => $s, 'wire' => 'ouvrirTache('.$t->id.')', 'l' => 'Rendre mon travail', 'ic' => 'fa-paper-plane'];
        if ($t = $ouvertes->first(fn ($t) => filled($t->manager_comment))) {
            return $rendre($t, 'À reprendre', $resp.' vous demande une correction. Lisez son commentaire dans la tâche.');
        }
        if ($t = $ouvertes->first->isLate()) {
            return $rendre($t, 'En retard', 'C\'était à rendre pour le '.$t->due_on->translatedFormat('j F').'.');
        }
        if ($p->day() >= RecoProject::DAYS - 5 && $ouvertes->isEmpty()) {
            return ['k' => 'Dernière étape', 't' => 'Rendez votre rapport final', 's' => 'Fin de la RECO 60 le '.$p->endsOn()->translatedFormat('j F').'.', 'vue' => 'rapport', 'l' => 'Déposer mon rapport', 'ic' => 'fa-cloud-arrow-up'];
        }
        if ($t = $ouvertes->first()) {
            return $rendre($t, 'Prochaine tâche', $t->due_on ? 'À rendre pour le '.$t->due_on->translatedFormat('l j F').'.' : 'Sans date limite.');
        }

        return ['k' => 'Tout est à jour', 't' => $p->tasks->contains('status', 'a_confirmer') ? 'Votre travail attend une confirmation' : 'Aucune tâche pour le moment',
            's' => 'Notez dans votre journal ce que vous avez fait aujourd\'hui.', 'wire' => 'ouvrirJournal', 'l' => 'Ajouter une activité', 'ic' => 'fa-plus'];
    }

    public function render()
    {
        $s = $this->student();
        $fs = $this->formationsReco();
        $f = $this->formation();
        $p = $this->projet()?->load('entries.feedbackAuthor', 'evaluator', 'company.pages', 'company.documents', 'company.user', 'tasks.page', 'attendances', 'reviews');

        return $this->page('livewire.etudiant.reco', compact('s', 'fs', 'f', 'p') + ['action' => $p ? $this->prochaine($p) : null], 'RECO 60', 'Espace étudiant <span class="sep">›</span> RECO 60');
    }
}
