<?php

namespace App\Livewire\Gestion;

use App\Livewire\Concerns\PorteeFormations;
use App\Livewire\Page;
use App\Models\RecoProject;
use App\Models\RecoTask;
use App\Notifications\Avis;
use App\Services\RecoAttribution;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/** RECO 60 : suivi des étudiants, tâches données par les entreprises et pointage. */
class Reco extends Page
{
    use PorteeFormations;

    public const VUES = ['suivi', 'taches', 'pointage'];

    #[Url(except: 'suivi')]
    public string $vue = 'suivi';

    #[Url(except: '')]
    public string $statut = '';

    #[Url(except: '')]
    public string $formation = '';

    #[Url(except: '')]
    public string $q = '';

    /** Filtre de l'onglet Tâches : un statut de tâche ou « retard ». */
    #[Url(except: '')]
    public string $tache = '';

    /** Dernier jour affiché dans l'onglet Pointage. */
    public string $jusquau = '';

    public function mount(): void
    {
        $this->jusquau = now()->toDateString();
    }

    public function voir(string $vue): void
    {
        $this->vue = in_array($vue, self::VUES, true) ? $vue : 'suivi';
    }

    public function semaine(int $sens): void
    {
        $d = Carbon::parse($this->jusquau)->addWeeks($sens <=> 0);
        $this->jusquau = ($d->isFuture() ? now() : $d)->toDateString();
    }

    public function relancer(int $projectId): void
    {
        $p = RecoProject::with('student.user', 'tasks', 'attendances', 'entries')->findOrFail($projectId);
        $this->verifierFormation($p->formation_id);
        abort_unless($p->status === 'en_cours', 422);
        $p->student->user->notify(new Avis('Votre RECO 60 vous attend', 'Jour '.$p->day().' sur 60 chez « '.$p->name.' ». Pointez votre journée et avancez vos tâches. '.implode('. ', $p->alerts()), route('etudiant.reco'), 'fa-hourglass-half', 'warn', true));
        $this->toast('Relance envoyée à '.$p->student->user->name.'.');
    }

    public function render(RecoAttribution $attribution)
    {
        $fids = $this->formationsGerees();
        $formations = $this->listeFormations()->where('has_reco', true)->values();
        $all = RecoProject::with('student.user', 'formation', 'company', 'tasks.page', 'attendances', 'entries')
            ->when($fids !== null, fn ($q) => $q->whereIn('formation_id', $fids))
            ->when($this->formation, fn ($q) => $q->where('formation_id', $this->formation))->get();
        $terme = mb_strtolower(trim($this->q));
        $trouves = $all->when($terme !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p->student->user->name.' '.$p->student->matricule.' '.$p->name.' '.$p->company?->name), $terme)));
        $ouverts = $all->whereIn('status', RecoProject::OPEN);
        $data = ['all' => $all, 'ouverts' => $ouverts, 'formations' => $formations, 'items' => collect(), 'taches' => collect(), 'jours' => collect(), 'pointes' => collect()];

        if ($this->vue === 'taches') {
            $data['taches'] = $trouves->whereIn('status', RecoProject::OPEN)->flatMap(fn ($p) => $p->tasks->each->setRelation('project', $p))
                ->when($this->tache === 'retard', fn ($c) => $c->filter->isLate())
                ->when(isset(RecoTask::STATUSES[$this->tache]), fn ($c) => $c->where('status', $this->tache))
                ->sortBy(fn ($t) => [$t->status === 'termine' ? 1 : 0, $t->due_on?->toDateString() ?? '9999'])->values();
        } elseif ($this->vue === 'pointage') {
            $fin = Carbon::parse($this->jusquau);
            $data['jours'] = collect(range(13, 0))->map(fn ($i) => $fin->copy()->subDays($i));
            $data['pointes'] = $trouves->whereIn('status', RecoProject::OPEN)->sortBy(fn ($p) => $p->student->user->name);
        } else {
            $ordre = ['rendu' => 0, 'en_cours' => 1, 'evalue' => 2, 'interrompu' => 3];
            $data['items'] = $trouves->when($this->statut, fn ($c) => $c->where('status', $this->statut), fn ($c) => $c->where('status', '!=', 'interrompu'))
                ->sortBy(fn ($p) => [$ordre[$p->status], -count($p->alerts()), -$p->day()]);
        }
        $data['attente'] = $attribution->enAttente()->whereIn('formation.id', $formations->pluck('id'))->when($this->formation, fn ($c) => $c->where('formation.id', (int) $this->formation));

        return $this->page('livewire.gestion.reco', $data, 'RECO 60', $this->filAriane('RECO 60'));
    }
}
