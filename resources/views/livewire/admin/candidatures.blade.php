<div>
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom, référence, e-mail, téléphone…" wire:model.live.debounce.300ms="q"></label>
  </div>
  <div class="seg seg-soft mb-3 flex-wrap">
    <button type="button" class="{{ $etape === 'actives' ? 'on' : '' }}" wire:click="$set('etape','actives')">En cours <span class="cnt">{{ $counts->except(['paiement', 'refusee'])->sum() }}</span></button>
    @foreach (\Illuminate\Support\Arr::except(\App\Models\Candidature::STAGES, 'activee') as $k => [$l])
      @continue($k === 'paiement' && empty($counts[$k]) && $etape !== $k)
      <button type="button" class="{{ $etape === $k ? 'on' : '' }}" wire:click="$set('etape','{{ $k }}')">{{ $k === 'paiement' ? 'Comptes à activer' : $l }} <span class="cnt">{{ $counts[$k] ?? 0 }}</span></button>
      @if ($k === 'recue')
    @if ($aEvaluer || $etape === 'evaluer')<button type="button" class="{{ $etape === 'evaluer' ? 'on' : '' }}" wire:click="$set('etape','evaluer')">Tests à évaluer <span class="cnt">{{ $aEvaluer }}</span></button>@endif
      @endif
    @endforeach
    @if ($anciens || $etape === 'anciens')<button type="button" class="{{ $etape === 'anciens' ? 'on' : '' }}" wire:click="$set('etape','anciens')">Anciens dossiers <span class="cnt">{{ $anciens }}</span></button>@endif
    <button type="button" class="{{ $etape === 'inscrits' ? 'on' : '' }}" wire:click="$set('etape','inscrits')">Déjà inscrits <span class="cnt">{{ count($raisons) }}</span></button>
    <button type="button" class="{{ $etape === 'toutes' ? 'on' : '' }}" wire:click="$set('etape','toutes')">Toutes</button>
  </div>
  @if ($etape === 'anciens')<p class="small muted mb-3">Dossiers reçus il y a plus de {{ \App\Models\Candidature::JOURS_ANCIEN }} jours et jamais étudiés. Ouvrez un dossier pour le reprendre : il quitte cette liste dès qu’il change d’étape.</p>@endif
  @if ($etape === 'inscrits')<p class="small muted mb-3">Ces personnes ont déjà un compte ou ont fait leur premier versement : elles ne comptent plus dans les préinscriptions. Sous chaque nom, la raison du classement.</p>@endif
  <div class="panel tbl d-none d-lg-block" wire:loading.class="wire-loading">
    <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Candidat</th><th>Formations</th><th>Modalité</th><th>Provenance</th><th>Reçue</th><th>Étape</th><th></th></tr></thead><tbody>
      @forelse ($items as $c)
        @if ($groupes && ($loop->first || ($c->stage === 'recue') !== ($items[$loop->index - 1]->stage === 'recue')))<tr class="grp {{ $c->stage === 'recue' ? 'grp-recu' : '' }}"><th colspan="7" scope="colgroup">{{ $c->stage === 'recue' ? 'Dossiers reçus, à étudier' : 'Dossiers déjà traités' }}</th></tr>@endif
        <tr>
          <td><div class="d-flex align-items-center gap-3"><a class="et-photo" href="{{ route('admin.candidature', $c) }}" wire:navigate tabindex="-1" aria-hidden="true"><x-avatar liste :src="$c->photoUrl()" :name="$c->full_name" /></a>
            <div class="cand-id"><div class="fw-sb">{{ $c->full_name }}</div><div class="mono small muted">{{ $c->reference }}</div><div class="small muted">{{ $c->email }}<br>{{ $c->phone }}</div>
              <div class="cand-lieu"><i class="fa-solid fa-location-dot" aria-hidden="true"></i>{{ $c->lieu() ?? 'Lieu non précisé' }}</div>@if ($etape !== 'refusee' && ($pq = $raisons[$c->id] ?? null))<div class="cand-inscrit"><i class="fa-solid fa-user-check" aria-hidden="true"></i>{{ $pq }}</div>@endif</div></div></td>
          <td>@foreach ($c->formations as $code)<x-fchip :code="$code" /> @endforeach</td>
          <td class="small">{{ $c->mode ?? '—' }}</td>
          <td class="small">{{ $c->attributionLabel() }}</td>
          <td class="small">{{ $c->created_at->diffForHumans() }}</td>
          <td><x-pill :tone="$c->stageTone()">{{ $c->stageLabel() }}</x-pill>@if ($t = $c->etiquetteTest())<x-pill :tone="$t[1]" :nodot="true" class="tag-test mt-1"><i class="fa-solid {{ $t[2] }}"></i>{{ strtok($t[0], ",") }}</x-pill>@endif@if ($c->stage !== 'refusee')<div class="pos-etape" title="{{ $c->stageLabel() }}">@for ($p = 0; $p < 5; $p++)<i class="{{ $p <= $c->stageIndex() ? 'on' : '' }}"></i>@endfor<span>Étape {{ $c->stageIndex() + 1 }} sur 5</span></div>@endif</td>
          <td class="table-actions"><a class="btn btn-ghost btn-sm" href="{{ route('admin.candidature', $c) }}" wire:navigate>Ouvrir</a></td>
        </tr>
      @empty
        <tr><td colspan="7"><x-empty title="Aucune candidature" /></td></tr>
      @endforelse
    </tbody></table></div>
  </div>
  <div class="d-lg-none" wire:loading.class="wire-loading">
    @forelse ($items as $c)
      @if ($groupes && ($loop->first || ($c->stage === 'recue') !== ($items[$loop->index - 1]->stage === 'recue')))<h2 class="grp-t {{ $c->stage === 'recue' ? 'grp-recu' : '' }}">{{ $c->stage === 'recue' ? 'Dossiers reçus, à étudier' : 'Dossiers déjà traités' }}</h2>@endif
      <x-panel :p0="true" class="mb-2">
        <div class="row-item cand-carte">
          <x-avatar liste :src="$c->photoUrl()" :name="$c->full_name" />
          <div class="ri-main">
            <div class="ri-t">{{ $c->full_name }}</div>
            <div class="ri-s"><span class="mono">{{ $c->reference }}</span> · {{ $c->created_at->diffForHumans() }}</div>
            <div class="cand-lieu"><i class="fa-solid fa-location-dot" aria-hidden="true"></i>{{ $c->lieu() ?? 'Lieu non précisé' }}</div>@if ($etape !== 'refusee' && ($pq = $raisons[$c->id] ?? null))<div class="cand-inscrit"><i class="fa-solid fa-user-check" aria-hidden="true"></i>{{ $pq }}</div>@endif@if ($c->stage !== 'refusee')<div class="pos-etape" title="{{ $c->stageLabel() }}">@for ($p = 0; $p < 5; $p++)<i class="{{ $p <= $c->stageIndex() ? 'on' : '' }}"></i>@endfor<span>Étape {{ $c->stageIndex() + 1 }} sur 5</span></div>@endif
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
