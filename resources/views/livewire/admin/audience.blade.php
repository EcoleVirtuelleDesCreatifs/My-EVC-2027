@php($iconeCanal = ['Direct' => 'fa-link', 'Recherche' => 'fa-magnifying-glass', 'Réseaux sociaux' => 'fa-share-nodes', 'Référent' => 'fa-arrow-right-to-bracket', 'Campagne' => 'fa-bullhorn', 'Publicité' => 'fa-rectangle-ad'])
@php($maxCourbe = max(1, $courbe->max('n')))
<div>
  {{-- Période --}}
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div class="small muted"><i class="fa-solid fa-circle text-success me-1" style="font-size:8px"></i>{{ $kpis['enligne'] }} visiteur{{ $kpis['enligne'] > 1 ? 's' : '' }} en ligne en ce moment</div>
    <div class="btn-group" role="group" aria-label="Période">
      @foreach ([7, 30, 90] as $j)
        <button type="button" wire:click="$set('periode', {{ $j }})" class="btn btn-sm {{ $periode === $j ? 'btn-primary' : 'btn-quiet' }}">{{ $j }} jours</button>
      @endforeach
    </div>
  </div>

  {{-- Indicateurs clés --}}
  <div class="row g-2 mb-4">
    @foreach ([['fa-eye', $kpis['visites'], 'visites'], ['fa-users', $kpis['visiteurs'], 'visiteurs uniques'], ['fa-file-lines', $kpis['pages_visiteur'], 'pages par visiteur'], ['fa-bolt', $kpis['enligne'], 'en ligne maintenant']] as [$ic, $n, $l])
      <div class="col-6 col-xl-3">
        <div class="d-flex align-items-center gap-2 p-3 rounded-4 h-100" style="border:1px solid var(--line,#e5e7eb);background:var(--surface)">
          <span class="icon-sq text-white" style="background:var(--cor,#F39822)"><i class="fa-solid {{ $ic }}"></i></span>
          <span class="d-flex flex-column" style="line-height:1.15"><b style="font-size:1.15rem">{{ $n }}</b><small class="muted">{{ $l }}</small></span>
        </div>
      </div>
    @endforeach
  </div>

  {{-- Courbe des visites --}}
  <x-panel title="Visites par jour" subtitle="Pages vues du site vitrine" :p0="true">
    <div class="p-3">
      <div class="d-flex align-items-end gap-1" style="height:140px" role="img" aria-label="Courbe des visites quotidiennes">
        @foreach ($courbe as $j)
          <div class="flex-fill d-flex flex-column justify-content-end h-100" title="{{ $j['label'] }} : {{ $j['n'] }} visite{{ $j['n'] > 1 ? 's' : '' }}" style="min-width:4px">
            <div style="height:{{ max(3, round($j['n'] / $maxCourbe * 100)) }}%;background:{{ $j['n'] ? 'var(--cor,#F39822)' : 'var(--soft,#e9edf5)' }};border-radius:3px 3px 0 0"></div>
          </div>
        @endforeach
      </div>
      <div class="d-flex justify-content-between small muted mt-2">
        <span>{{ $courbe->first()['label'] ?? '' }}</span><span>{{ $courbe->last()['label'] ?? '' }}</span>
      </div>
    </div>
  </x-panel>

  <div class="row g-4 mt-1">
    {{-- Sources de trafic --}}
    <div class="col-lg-6">
      <x-panel title="Sources de trafic" subtitle="D'où viennent les visiteurs" :p0="true">
        @php($totalCanaux = max(1, $canaux->sum('n')))
        @forelse ($canaux as $c)
          <div class="row-item py-2">
            <span class="icon-sq" style="background:var(--soft,#e9edf5);color:var(--muted,#6b7280);width:30px;height:30px;font-size:12px"><i class="fa-solid {{ $iconeCanal[$c->channel] ?? 'fa-link' }}"></i></span>
            <div class="ri-main">
              <div class="d-flex justify-content-between"><div class="ri-t">{{ $c->channel }}</div><span class="small fw-semibold">{{ $c->n }} · {{ round($c->n / $totalCanaux * 100) }} %</span></div>
              <div class="mt-1" style="height:5px;background:var(--soft,#e9edf5);border-radius:3px"><div style="height:100%;width:{{ round($c->n / $totalCanaux * 100) }}%;background:var(--cor,#F39822);border-radius:3px"></div></div>
            </div>
          </div>
        @empty
          <div class="p-3"><x-empty title="Pas encore de données" text="Les canaux d'acquisition apparaîtront dès les premières visites." /></div>
        @endforelse

        @if ($sources->isNotEmpty())
          <div class="px-3 pt-3 pb-1 small fw-semibold text-uppercase muted" style="letter-spacing:.4px">Sources détaillées</div>
          @foreach ($sources as $s)
            <div class="row-item py-2">
              <div class="ri-main"><div class="ri-t">{{ $s->source }}</div><div class="ri-s">{{ $s->channel }}</div></div>
              <span class="small fw-semibold">{{ $s->n }}</span>
            </div>
          @endforeach
        @endif
      </x-panel>
    </div>

    {{-- Géographie --}}
    <div class="col-lg-6">
      <div class="stack">
        <x-panel title="Pays" :p0="true">
          @forelse ($pays as $p)
            <div class="row-item py-2">
              <span style="font-size:18px;line-height:1;flex:none">{{ \App\Models\SiteVisit::drapeau($p->country_code) }}</span>
              <div class="ri-main"><div class="ri-t">{{ $p->country }}</div></div>
              <span class="small fw-semibold">{{ $p->n }}</span>
            </div>
          @empty
            <div class="p-3"><x-empty title="Aucune donnée" text="La géolocalisation arrive avec les premières visites." /></div>
          @endforelse
        </x-panel>

        <x-panel title="Villes" :p0="true">
          @forelse ($villes as $v)
            <div class="row-item py-2">
              <div class="ri-main"><div class="ri-t">{{ $v->city }} <span class="muted">{{ \App\Models\SiteVisit::drapeau($v->country_code) }}</span></div></div>
              <span class="small fw-semibold">{{ $v->n }}</span>
            </div>
          @empty
            <div class="p-3"><x-empty title="Aucune donnée" /></div>
          @endforelse
        </x-panel>

        <x-panel title="Appareils" :p0="true">
          @php($totalApp = max(1, $appareils->sum('n')))
          @php($iconeApp = ['mobile' => 'fa-mobile-screen', 'tablette' => 'fa-tablet-screen-button', 'ordinateur' => 'fa-laptop'])
          @foreach ($appareils as $a)
            <div class="row-item py-2">
              <span class="icon-sq" style="background:var(--soft,#e9edf5);color:var(--muted,#6b7280);width:30px;height:30px;font-size:12px"><i class="fa-solid {{ $iconeApp[$a->device] ?? 'fa-question' }}"></i></span>
              <div class="ri-main"><div class="ri-t">{{ ucfirst($a->device ?? 'Inconnu') }}</div></div>
              <span class="small fw-semibold">{{ $a->n }} · {{ round($a->n / $totalApp * 100) }} %</span>
            </div>
          @endforeach
        </x-panel>
      </div>
    </div>
  </div>

  <div class="row g-4 mt-1">
    {{-- Pages les plus vues --}}
    <div class="col-lg-6">
      <x-panel title="Pages les plus consultées" :p0="true">
        @forelse ($pages as $i => $p)
          <div class="row-item py-2">
            <span class="muted small fw-bold" style="width:18px;flex:none">{{ $i + 1 }}</span>
            <div class="ri-main"><div class="ri-t mono" style="white-space:normal">{{ str($p->path)->limit(48) }}</div><div class="ri-s">{{ $p->v }} visiteur{{ $p->v > 1 ? 's' : '' }} unique{{ $p->v > 1 ? 's' : '' }}</div></div>
            <span class="small fw-semibold">{{ $p->n }}</span>
          </div>
        @empty
          <div class="p-3"><x-empty title="Aucune donnée" /></div>
        @endforelse
      </x-panel>
    </div>

    {{-- En direct --}}
    <div class="col-lg-6">
      <x-panel title="En ce moment sur le site" :p0="true">
        <x-slot:tools><x-pill :tone="$enDirect->count() ? 'ok' : 'mute'">{{ $enDirect->count() }} en ligne</x-pill></x-slot:tools>
        @forelse ($enDirect->take(10) as $v)
          <div class="row-item py-2">
            <span style="font-size:20px;line-height:1;flex:none" title="{{ $v->country ?? 'Inconnu' }}">{{ \App\Models\SiteVisit::drapeau($v->country_code) }}</span>
            <div class="ri-main"><div class="ri-t">{{ $v->city ?: '—' }}@if ($v->country)<span class="muted"> · {{ $v->country }}</span>@endif</div><div class="ri-s" style="white-space:normal">consulte <span class="mono">{{ str($v->path)->limit(40) }}</span></div></div>
            <span class="small muted text-nowrap">{{ $v->created_at->diffForHumans(short: true) }}</span>
          </div>
        @empty
          <div class="p-3"><x-empty title="Personne en ce moment" text="Les visiteurs actifs dans les 15 dernières minutes apparaissent ici." /></div>
        @endforelse
      </x-panel>
    </div>
  </div>
</div>
