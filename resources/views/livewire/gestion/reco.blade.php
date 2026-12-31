@php($taches = $taches ?? collect())
<div wire:poll.30s.visible>
  @include('livewire.gestion._reco-onglets', ['actif' => $vue])
  @php($retards = $ouverts->sum(fn ($p) => $p->tasks->filter->isLate()->count()))
  @php($inactifs = $ouverts->filter->isInactive()->count())
  @php($confirmer = $ouverts->whereNotNull('reco_company_id')->sum(fn ($p) => $p->aConfirmer()))
  <div class="stat-grid mb-4">
    <x-kpi label="RECO en cours" :value="$all->where('status', 'en_cours')->count()" icon="fa-hourglass-half" tone="info" :sub="$inactifs ? $inactifs.' sans activité depuis 7 jours' : 'Tous actifs cette semaine'" :sub-tone="$inactifs ? 'bad' : null" />
    <x-kpi label="À confirmer" :value="$confirmer" icon="fa-user-check" :tone="$confirmer ? 'warn' : 'ok'" sub="Par les responsables d'entreprise" />
    <x-kpi label="Tâches en retard" :value="$retards" icon="fa-triangle-exclamation" :tone="$retards ? 'warn' : 'ok'" :sub="$ouverts->sum(fn ($p) => $p->tasksDone()).' terminées sur '.$ouverts->sum(fn ($p) => $p->tasks->count())" />
    <x-kpi label="Rapports à évaluer" :value="$all->where('status', 'rendu')->count()" icon="fa-file-circle-check" :tone="$all->where('status', 'rendu')->count() ? 'warn' : 'ok'" :sub="$all->where('status', 'evalue')->count().' déjà évalué(s)'" />
  </div>

  <div class="filters-row mb-3">
    <label class="search-field mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Étudiant ou entreprise…" wire:model.live.debounce.300ms="q" aria-label="Rechercher"></label>
    @if ($vue === 'suivi')
      <select class="form-select" wire:model.live="statut" aria-label="Statut"><option value="">Tous les statuts</option>@foreach (\App\Models\RecoProject::STATUSES as $k => [$l])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
    @elseif ($vue === 'taches')
      <select class="form-select" wire:model.live="tache" aria-label="Statut de la tâche"><option value="">Toutes les tâches</option><option value="retard">En retard</option>@foreach (\App\Models\RecoTask::STATUSES as $k => [$l])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
    @endif
    @if ($formations->count() > 1)<select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>@endif
  </div>

  @if ($vue === 'taches')
    <div class="panel tbl"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Tâche</th><th>Étudiant</th><th>Page</th><th>Échéance</th><th>Statut</th><th></th></tr></thead><tbody>
      @forelse ($taches as $t)
        <tr wire:key="t{{ $t->id }}"><td style="min-width:220px"><b>{{ $t->title }}</b>@if ($t->manager_comment)<div class="small muted">À reprendre : {{ \Illuminate\Support\Str::limit(\App\Support\TexteRiche::texte($t->manager_comment), 90) }}</div>@elseif ($t->student_note)<div class="small muted">{{ \Illuminate\Support\Str::limit(\App\Support\TexteRiche::texte($t->student_note), 90) }}</div>@endif</td>
          <td>{{ $t->project->student->user->name }}<div class="small muted">{{ $t->project->company?->name }}</div></td>
          <td class="small">{{ $t->page?->label() ?? '—' }}</td>
          <td class="small text-nowrap">{{ $t->due_on?->translatedFormat('j M Y') ?? '—' }}@if ($t->isLate())<span class="reco-alert">En retard</span>@endif</td>
          <td><x-pill :tone="$t->statusTone()">{{ $t->statusLabel() }}</x-pill></td>
          <td class="table-actions"><a class="btn btn-ghost btn-sm" href="{{ gestion_route('reco.fiche', $t->project) }}" wire:navigate>Ouvrir</a></td></tr>
      @empty
        <tr><td colspan="6"><x-empty title="Aucune tâche" text="Les tâches apparaissent ici dès qu'un responsable d'entreprise en confie une." /></td></tr>
      @endforelse
    </tbody></table></div></div>
  @elseif ($vue === 'pointage')
    <x-panel :title="'Du '.$jours->first()->translatedFormat('j F').' au '.$jours->last()->translatedFormat('j F Y')" :p0="true">
      <x-slot:tools><button class="btn btn-ghost btn-sm" wire:click="semaine(-1)"><i class="fa-solid fa-chevron-left"></i>Semaine précédente</button>@if (! $jours->last()->isToday())<button class="btn btn-ghost btn-sm" wire:click="semaine(1)">Semaine suivante<i class="fa-solid fa-chevron-right"></i></button>@endif</x-slot:tools>
      <div class="table-responsive"><table class="table align-middle mb-0 matrix reco-cal"><thead><tr><th>Étudiant</th>@foreach ($jours as $j)<th>{{ mb_substr($j->translatedFormat('D'), 0, 3) }}<br>{{ $j->format('d') }}</th>@endforeach<th title="Jours de présence confirmés">Total</th></tr></thead><tbody>
        @forelse ($pointes as $p)
          @php($parJour = $p->attendances->keyBy(fn ($a) => $a->day->toDateString()))
          <tr wire:key="p{{ $p->id }}"><td style="min-width:190px"><b>{{ $p->student->user->name }}</b><div class="small muted">{{ $p->company?->name ?? $p->name }}</div></td>
            @foreach ($jours as $j)
              @php($a = $parJour->get($j->toDateString()))
              <td>@if ($a)<span class="rk {{ $a->status }} {{ $a->confirmed_at ? '' : 'wait' }}" title="{{ $a->statusLabel() }}{{ $a->confirmed_at ? '' : ' — à confirmer' }}">{{ mb_substr($a->statusLabel(), 0, 1) }}</span>@else<span class="muted" aria-label="Non pointé">·</span>@endif</td>
            @endforeach
            <td><b>{{ $p->daysPresent() }}</b></td></tr>
        @empty
          <tr><td colspan="16"><x-empty title="Aucun RECO 60 en cours" /></td></tr>
        @endforelse
      </tbody></table></div>
      <p class="small muted m-0 p-3 reco-cal"><span class="rk present">P</span> présent &nbsp; <span class="rk retard">R</span> retard &nbsp; <span class="rk absent">A</span> absent &nbsp; <span class="rk wait">P</span>  pointillés : à confirmer par le responsable</p>
    </x-panel>
  @else
    <div class="panel tbl"><div class="table-responsive"><table class="table align-middle mb-0 reco-tbl"><thead><tr><th>Étudiant</th><th>Entreprise</th><th>Avancement</th><th>Tâches</th><th>Présences</th><th>Activité</th><th>Statut</th><th></th></tr></thead><tbody>
      @forelse ($items as $p)
        <tr wire:key="s{{ $p->id }}"><td style="min-width:170px"><b>{{ $p->student->user->name }}</b><div class="small muted mono">{{ $p->student->matricule }}</div></td>
          <td style="min-width:170px"><x-fchip :code="$p->formation->code" /> {{ $p->company?->name ?? $p->name }}@foreach ($p->alerts() as $al)<span class="reco-alert">{{ $al }}</span>@endforeach</td>
          <td style="min-width:130px"><div class="small muted">Jour {{ $p->day() }} / 60</div><x-bar :pct="$p->day() / 60 * 100" tone="cor" /></td>
          <td class="text-nowrap">{{ $p->tasksDone() }} / {{ $p->tasks->count() }}</td>
          <td>{{ $p->daysPresent() }}</td>
          <td class="small">{{ $p->lastActivity()?->diffForHumans() ?? 'Aucune' }}</td>
          <td><x-pill :tone="$p->statusTone()">{{ $p->statusLabel() }}</x-pill></td>
          <td class="table-actions"><div class="d-inline-flex flex-column gap-1">
            @if ($p->isInactive())<button class="btn btn-quiet btn-sm" wire:click="relancer({{ $p->id }})" wire:confirm="Envoyer une relance à {{ $p->student->user->name }} (notification et e-mail) ?"><i class="fa-solid fa-bell"></i>Relancer</button>@endif
            <a class="btn btn-sm {{ $p->status === 'rendu' ? 'btn-primary' : 'btn-ghost' }}" href="{{ gestion_route('reco.fiche', $p) }}" wire:navigate>{{ $p->status === 'rendu' ? 'Évaluer' : 'Ouvrir' }}</a></div></td></tr>
      @empty
        <tr><td colspan="8"><x-empty title="Aucun RECO 60" text="Les étudiants apparaissent ici dès qu'une entreprise leur est attribuée." /></td></tr>
      @endforelse
    </tbody></table></div></div>
    @if ($attente->isNotEmpty())
      <x-panel title="En attente d'une entreprise" :sub="$attente->count().' étudiant(s)'" :p0="true" class="mt-4">
        @if (auth()->user()->can('admin.reco') && auth()->user()->space() !== 'formateur')<x-slot:tools><a class="btn btn-primary btn-sm" href="{{ route('admin.reco.entreprises', ['etat' => 'libre']) }}" wire:navigate><i class="fa-solid fa-building"></i>Attribuer une entreprise</a></x-slot:tools> @endif
        @foreach ($attente as $x)
          <div class="row-item"><x-avatar liste :src="$x['student']->photoUrl()" :name="$x['student']->user->name" /><div class="ri-main"><div class="ri-t">{{ $x['student']->user->name }}</div><div class="ri-s">{{ $x['formation']->short_name }}@if ($x['project']) · RECO déjà lancé : {{ $x['project']->name }}@endif</div></div></div>
        @endforeach
      </x-panel>
    @endif
  @endif
</div>
