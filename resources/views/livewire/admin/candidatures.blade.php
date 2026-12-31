<div>
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom, référence, e-mail, téléphone…" wire:model.live.debounce.300ms="q"></label>
  </div>
  <div class="seg seg-soft mb-3 flex-wrap">
    <button type="button" class="{{ $etape === 'actives' ? 'on' : '' }}" wire:click="$set('etape','actives')">En cours <span class="cnt">{{ $counts->except(['activee', 'refusee'])->sum() }}</span></button>
    @foreach (\App\Models\Candidature::STAGES as $k => [$l])
      <button type="button" class="{{ $etape === $k ? 'on' : '' }}" wire:click="$set('etape','{{ $k }}')">{{ $l }} <span class="cnt">{{ $counts[$k] ?? 0 }}</span></button>
      @if ($k === 'recue')
    @if ($aEvaluer || $etape === 'evaluer')<button type="button" class="{{ $etape === 'evaluer' ? 'on' : '' }}" wire:click="$set('etape','evaluer')">Tests à évaluer <span class="cnt">{{ $aEvaluer }}</span></button>@endif
      @endif
    @endforeach
    <button type="button" class="{{ $etape === 'toutes' ? 'on' : '' }}" wire:click="$set('etape','toutes')">Toutes</button>
  </div>
  <div class="panel tbl d-none d-lg-block" wire:loading.class="wire-loading">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Candidat</th><th>Référence</th><th>Formations</th><th>Modalité</th><th>Provenance</th><th>Reçue</th><th>Étape</th><th></th></tr></thead><tbody>
      @forelse ($items as $c)
        @if ($groupes && ($loop->first || ($c->stage === 'recue') !== ($items[$loop->index - 1]->stage === 'recue')))<tr class="grp {{ $c->stage === 'recue' ? 'grp-recu' : '' }}"><th colspan="8" scope="colgroup">{{ $c->stage === 'recue' ? 'Dossiers reçus, à étudier' : 'Dossiers déjà traités' }}</th></tr>@endif
        <tr>
          <td><div class="fw-sb">{{ $c->full_name }}</div><div class="small muted">{{ $c->email }} · {{ $c->phone }}</div></td>
          <td class="mono small">{{ $c->reference }}</td>
          <td>@foreach ($c->formations as $code)<x-fchip :code="$code" /> @endforeach</td>
          <td class="small">{{ $c->mode ?? '—' }}</td>
          <td class="small">{{ $c->attributionLabel() }}</td>
          <td class="small">{{ $c->created_at->diffForHumans() }}</td>
          <td><x-pill :tone="$c->stageTone()">{{ $c->stageLabel() }}</x-pill>@if ($t = $c->etiquetteTest())<x-pill :tone="$t[1]" :nodot="true" class="tag-test mt-1"><i class="fa-solid {{ $t[2] }}"></i>{{ strtok($t[0], ",") }}</x-pill>@endif</td>
          <td class="table-actions"><a class="btn btn-ghost btn-sm" href="{{ route('admin.candidature', $c) }}" wire:navigate>Ouvrir</a></td>
        </tr>
      @empty
        <tr><td colspan="8"><x-empty title="Aucune candidature" /></td></tr>
      @endforelse
    </tbody></table></div>
  </div>
  <div class="d-lg-none" wire:loading.class="wire-loading">
    @forelse ($items as $c)
      @if ($groupes && ($loop->first || ($c->stage === 'recue') !== ($items[$loop->index - 1]->stage === 'recue')))<h2 class="grp-t {{ $c->stage === 'recue' ? 'grp-recu' : '' }}">{{ $c->stage === 'recue' ? 'Dossiers reçus, à étudier' : 'Dossiers déjà traités' }}</h2>@endif
      <x-panel :p0="true" class="mb-2">
        <div class="row-item" style="align-items:flex-start">
          <x-avatar :src="$c->photoUrl()" :name="$c->full_name" :size="42" />
          <div class="ri-main">
            <div class="ri-t">{{ $c->full_name }}</div>
            <div class="ri-s"><span class="mono">{{ $c->reference }}</span> · {{ $c->created_at->diffForHumans() }}</div>
            <div class="ri-s d-flex flex-wrap gap-1 mt-1">@foreach ($c->formations as $code)<x-fchip :code="$code" />@endforeach<span class="small muted">{{ $c->mode ?? '' }} · {{ $c->attributionLabel() }}</span></div>
            @if ($t = $c->etiquetteTest())<x-pill :tone="$t[1]" :nodot="true" class="tag-test mt-2"><i class="fa-solid {{ $t[2] }}"></i>{{ strtok($t[0], ",") }}</x-pill>@endif
          </div>
          <x-pill :tone="$c->stageTone()">{{ $c->stageLabel() }}</x-pill>
          <a class="btn btn-ghost btn-sm" href="{{ route('admin.candidature', $c) }}" wire:navigate>Ouvrir</a>
        </div>
      </x-panel>
    @empty
      <x-panel><x-empty title="Aucune candidature" /></x-panel>
    @endforelse
  </div>
  <div class="mt-3">{{ $items->links() }}</div>
</div>
