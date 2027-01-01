@php($u = auth()->user()) @php($m = fn ($v) => $masquer ? '••••••' : fcfa($v))
<div>
  {{-- En-tête de pilotage --}}
  <section class="panel mb-4" style="background:linear-gradient(135deg,var(--lav,#1E1B4B),#2d2470);color:#fff;border:0">
    <div class="d-flex flex-wrap align-items-center gap-3 p-2">
      <x-avatar :src="$u->avatarUrl()" :name="$u->name" :size="52" style="font-size:1.1rem" />
      <div class="flex-grow-1 min-w-0">
        <div class="small" style="opacity:.75;text-transform:uppercase;letter-spacing:.1em;font-weight:700">{{ ucfirst(now()->translatedFormat('l j F Y')) }}</div>
        <h2 class="h4 mb-0" style="color:#fff">Bonjour {{ \Illuminate\Support\Str::before($u->name, ' ') }}</h2>
        <div class="small" style="opacity:.8">{{ $u->roleLabel() }} · {{ $actifs }} étudiant{{ $actifs > 1 ? 's' : '' }} actif{{ $actifs > 1 ? 's' : '' }}</div>
      </div>
      @can('admin.finances')
        <div class="text-end">
          <div class="small" style="opacity:.75">Solde de caisse <button type="button" class="btn btn-link p-0 border-0 align-baseline" style="color:#fff;opacity:.8" wire:click="basculerMontants" aria-label="{{ $masquer ? 'Afficher les montants' : 'Masquer les montants' }}" title="{{ $masquer ? 'Afficher les montants' : 'Masquer les montants' }}"><i class="fa-solid {{ $masquer ? 'fa-eye-slash' : 'fa-eye' }}"></i></button></div>
          <div class="h4 mb-0" style="color:#fff">{{ $m($caisse['balance']) }}</div>
          <div class="small" style="opacity:.8">Ce mois : +{{ $m($caisse['periodIn']) }} / −{{ $m($caisse['periodOut']) }}</div>
        </div>
      @endcan
    </div>
  </section>

  {{-- Priorités du jour --}}
  <section class="mb-4">
    <div class="d-flex align-items-center justify-content-between mb-2">
      <h2 class="h5 mb-0">À traiter</h2>
      <span class="small muted">{{ $actions->sum(fn ($a) => $a[1] > 0 ? 1 : 0) }} chantier{{ $actions->sum(fn ($a) => $a[1] > 0 ? 1 : 0) > 1 ? 's' : '' }} ouvert{{ $actions->sum(fn ($a) => $a[1] > 0 ? 1 : 0) > 1 ? 's' : '' }}</span>
    </div>
    <div class="row g-2">
      @forelse ($actions as [$icon, $n, $label, $href])
        <div class="col-6 col-md-4 col-xl-3">
          <a class="d-flex align-items-center gap-2 p-3 rounded-4 text-decoration-none h-100" href="{{ $href }}" wire:navigate
             style="border:1px solid var(--line,#e5e7eb);background:var(--surface);{{ $n > 0 ? '' : 'opacity:.55' }}">
            <span class="icon-sq {{ $n > 0 ? 'text-white' : '' }}" style="background:{{ $n > 0 ? 'var(--cor,#F39822)' : 'var(--soft,#e9edf5)' }};color:{{ $n > 0 ? '#fff' : 'var(--muted,#6b7280)' }}"><i class="fa-solid {{ $icon }}"></i></span>
            <span class="d-flex flex-column" style="line-height:1.15">
              <b class="{{ $n > 0 ? '' : 'muted' }}" style="font-size:1.1rem">{{ $n }}</b>
              <small class="muted">{{ $label }}</small>
            </span>
          </a>
        </div>
      @empty
        <div class="col-12"><span class="small muted"><i class="fa-solid fa-circle-check text-success me-1"></i>Rien en attente — tout est à jour.</span></div>
      @endforelse
    </div>
  </section>

  <x-stats-globales :x="$globales" />

  <div class="row g-4">
    {{-- Colonne principale --}}
    <div class="col-lg-7">
      {{-- Entonnoir admissions --}}
      @can('admin.candidatures')
        <x-panel title="Admission en cours" :p0="true" class="mb-4">
          <x-slot:tools><a class="btn btn-quiet btn-sm" href="{{ route('admin.candidatures') }}" wire:navigate>Toutes les préinscriptions</a></x-slot:tools>
          <div class="d-flex" style="overflow-x:auto">
            @foreach (['recue' => ['Dossiers reçus', 'fa-inbox', route('admin.candidatures', ['etape' => 'toutes'])], 'eligible' => ['Profils éligibles', 'fa-user-check', route('admin.candidatures', ['etape' => 'qualifiees'])], 'test' => ['Tests reçus', 'fa-clipboard-check', route('admin.candidatures', ['etape' => 'saop'])], 'paiement' => ['1ers versements', 'fa-money-bill-wave', auth()->user()->can('admin.finances') ? route('admin.finances', ['vue' => 'versements']) : route('admin.candidatures', ['etape' => 'toutes'])], 'activee' => ['Comptes activés', 'fa-circle-check', route('admin.etudiants', ['vue' => 'encours'])]] as $stage => [$label, $icon, $href])
              @php($n = $pipeline[$stage] ?? 0)
              <a class="flex-fill text-center text-decoration-none py-2 px-1" href="{{ $href }}" wire:navigate style="min-width:90px;{{ ! $loop->last ? 'border-right:1px solid var(--line,#e5e7eb)' : '' }}">
                <i class="fa-solid {{ $icon }} d-block mb-1" style="color:var(--cor,#F39822)"></i>
                <b class="d-block" style="font-size:1.3rem">{{ $n }}</b>
                <small class="muted d-block" style="font-size:.72rem">{{ $label }}</small>
              </a>
            @endforeach
          </div>
          <div class="px-3 pb-1">
            @php($totalPipe = max(1, $pipeline['recue'] ?? 0))
            <div class="position-relative rounded-3 overflow-hidden" style="height:8px;background:var(--soft,#e9edf5)">
              @foreach (collect(['recue' => '#8b9cf7', 'eligible' => '#5e7ce2', 'test' => '#F39822', 'paiement' => '#f7b955', 'activee' => '#3bbf7f'])->sortByDesc(fn ($c, $k) => $pipeline[$k] ?? 0) as $stage => $color)
                @if (($pipeline[$stage] ?? 0) > 0)<span class="position-absolute top-0 start-0 h-100" style="width:{{ round($pipeline[$stage] / $totalPipe * 100) }}%;background:{{ $color }}" title="{{ $pipeline[$stage] }}"></span>@endif
              @endforeach
            </div>
          </div>
          <div class="p-3 pt-2">
            <p class="small muted mb-1">{{ $sansCompte }} candidat{{ $sansCompte > 1 ? 's' : '' }} sans compte étudiant, du plus récent au plus ancien</p>
            @forelse ($candidatures as $c)
              <a class="row-item text-decoration-none" href="{{ route('admin.candidature', $c) }}" wire:navigate><x-avatar liste :src="$c->photoUrl()" :name="$c->full_name" />
                <div class="ri-main"><div class="ri-t">{{ $c->full_name }}</div><div class="ri-s">{{ implode(' + ', $c->formations) }} · {{ $c->created_at->diffForHumans() }}</div></div>@if ($t = $c->etiquetteTest())<x-pill :tone="$t[1]" :nodot="true" class="tag-test"><i class="fa-solid {{ $t[2] }}"></i>{{ strtok($t[0], ',') }}</x-pill>@endif<x-pill :tone="$c->stageTone()">{{ $c->stageLabel() }}</x-pill></a>
            @empty
              <div class="p-3"><x-empty title="Aucun candidat en attente de compte" /></div>
            @endforelse
          </div>
        </x-panel>
      @endcan

      {{-- Disponibilité projets --}}
      @if ($etats)
        <section class="panel dispo-band mb-4">
          <div class="db-h"><div><h2>Projets : qui est libre ?</h2><p class="small muted mb-0">{{ $etats['total'] }} étudiants actifs</p></div>
            <div class="ms-auto d-flex gap-2"><a class="btn btn-ghost btn-sm" href="{{ route('admin.disponibilite') }}" wire:navigate>Voir le détail</a><a class="btn btn-primary btn-sm" href="{{ route('admin.disponibilite', ['etat' => 'libre']) }}" wire:navigate><i class="fa-solid fa-paper-plane"></i>Donner un projet</a></div></div>
          @include('livewire.admin._dispo-stack', ['e' => $etats])
          <div class="db-legend">
            @foreach (['libre' => 'Libres', 'recu' => 'Projet reçu', 'encours' => 'En cours'] as $k => $l)<a class="db-item text-decoration-none" href="{{ route('admin.disponibilite', ['etat' => $k]) }}" wire:navigate><i class="ds-{{ $k }}"></i><b>{{ $etats[$k] }}</b><span>{{ $l }}</span></a>@endforeach
            @if ($etats['retard'])<a class="db-item text-decoration-none" href="{{ route('admin.disponibilite', ['etat' => 'retard']) }}" wire:navigate><i class="ds-retard"></i><b>{{ $etats['retard'] }}</b><span>En retard</span></a>@endif
          </div>
        </section>
      @endif
    </div>

    {{-- Colonne latérale --}}
    <div class="col-lg-5">
      <div class="stack">
        <x-panel title="Séances du jour" :p0="true">
          <x-slot:tools>@can('admin.formations')<a class="btn btn-quiet btn-sm" href="{{ route('admin.seances') }}" wire:navigate>Planning</a>@endcan</x-slot:tools>
          @forelse ($today as $x)
            <div class="row-item c-{{ $x->formation->code }}"><x-fchip :code="$x->formation->code" /><div class="ri-main"><div class="ri-t">{{ $x->title }}</div><div class="ri-s">{{ $x->hours() }} · {{ $x->trainer?->name }} · {{ $x->modeLabel() }}</div></div>@if ($x->isLive())<x-pill tone="acc">En cours</x-pill>@endif</div>
          @empty
            <div class="p-4 small muted"><i class="fa-regular fa-calendar me-1"></i>Aucune séance aujourd'hui.</div>
          @endforelse
        </x-panel>

        @can('admin.etudiants')
          @php($nbEnLigne = $connexions->filter(fn ($s) => $enLigneIds->contains($s->user_id))->count())
          <x-panel title="Étudiants connectés" :p0="true">
            <x-slot:tools><x-pill :tone="$nbEnLigne ? 'ok' : 'mute'">{{ $nbEnLigne }} en ligne</x-pill></x-slot:tools>
            @forelse ($connexions as $s)
              @php($online = $enLigneIds->contains($s->user_id))
              <a class="row-item text-decoration-none" href="{{ route('admin.etudiant', $s) }}" wire:navigate>
                <span style="position:relative;flex:none"><x-photo-etudiant :s="$s" /><i style="position:absolute;left:-3px;bottom:-3px;width:14px;height:14px;border-radius:50%;background:{{ $online ? 'var(--ok,#3bbf7f)' : 'var(--line,#d1d5db)' }};border:2px solid var(--surface,#fff)"></i></span>
                <div class="ri-main"><div class="ri-t">{{ $s->user->name }}</div><x-tag-eligibilite :s="$s" /><div class="ri-s mono">{{ $s->matricule }}</div></div>
                @if ($online)<x-pill tone="ok">En ligne</x-pill>
                @else<span class="small muted text-nowrap">{{ $s->user->last_login_at->diffForHumans(short: true) }}</span>@endif
              </a>
            @empty
              <div class="p-3"><x-empty title="Aucune connexion étudiante" text="Les étudiants apparaîtront ici après leur première connexion à MY EVC." /></div>
            @endforelse
          </x-panel>
        @endcan

        <x-panel title="Audience du site" :p0="true">
          <x-slot:tools><x-pill :tone="$enLigneVisiteurs->count() ? 'ok' : 'mute'">{{ $enLigneVisiteurs->count() }} en ligne</x-pill><a class="btn btn-quiet btn-sm" href="{{ route('admin.audience') }}" wire:navigate>Statistiques</a></x-slot:tools>
          <div class="d-flex gap-3 px-3 py-3 border-bottom">
            <div><div class="fw-bold">{{ $audience['jour'] }}</div><div class="small muted">visites aujourd'hui</div></div>
            <div><div class="fw-bold">{{ $audience['visiteurs_jour'] }}</div><div class="small muted">visiteurs uniques</div></div>
            <div><div class="fw-bold">{{ $audience['semaine'] }}</div><div class="small muted">visites 7 jours</div></div>
          </div>

          @if ($enLigneVisiteurs->isNotEmpty())
            <div class="px-3 pt-3 pb-1 small fw-semibold text-uppercase muted" style="letter-spacing:.4px">En ce moment</div>
            @foreach ($enLigneVisiteurs->take(6) as $v)
              <div class="row-item py-2">
                <span style="font-size:20px;line-height:1;flex:none" title="{{ $v->country ?? 'Inconnu' }}">{{ \App\Models\SiteVisit::drapeau($v->country_code) }}</span>
                <div class="ri-main"><div class="ri-t">{{ $v->city ?: '—' }}@if ($v->country)<span class="muted"> · {{ $v->country }}</span>@endif</div><div class="ri-s" style="white-space:normal">sur <span class="mono">{{ str($v->path)->limit(38) }}</span></div></div>
                <span class="small muted text-nowrap">{{ $v->created_at->diffForHumans(short: true) }}</span>
              </div>
            @endforeach
          @endif

          @if ($topPays->isNotEmpty())
            <div class="px-3 pt-3 pb-1 small fw-semibold text-uppercase muted" style="letter-spacing:.4px">Pays · 7 jours</div>
            @foreach ($topPays as $p)
              <div class="row-item py-2">
                <span style="font-size:18px;line-height:1;flex:none">{{ \App\Models\SiteVisit::drapeau($p->country_code) }}</span>
                <div class="ri-main"><div class="ri-t">{{ $p->country }}</div></div>
                <span class="small fw-semibold">{{ $p->n }}</span>
              </div>
            @endforeach
          @endif

          @if ($topVilles->isNotEmpty())
            <div class="px-3 pt-3 pb-1 small fw-semibold text-uppercase muted" style="letter-spacing:.4px">Villes · 7 jours</div>
            @foreach ($topVilles as $v)
              <div class="row-item py-2">
                <div class="ri-main"><div class="ri-t">{{ $v->city }} <span class="muted">{{ \App\Models\SiteVisit::drapeau($v->country_code) }}</span></div></div>
                <span class="small fw-semibold">{{ $v->n }}</span>
              </div>
            @endforeach
          @endif

          @if ($topPages->isNotEmpty())
            <div class="px-3 pt-3 pb-1 small fw-semibold text-uppercase muted" style="letter-spacing:.4px">Pages les plus vues · 7 jours</div>
            @foreach ($topPages as $p)
              <div class="row-item py-2">
                <div class="ri-main"><div class="ri-t mono" style="white-space:normal">{{ str($p->path)->limit(45) }}</div></div>
                <span class="small fw-semibold">{{ $p->n }}</span>
              </div>
            @endforeach
          @endif

          @if ($enLigneVisiteurs->isEmpty() && $topPays->isEmpty() && $topPages->isEmpty())
            <div class="p-3"><x-empty title="Aucune visite mesurée" text="Les visiteurs du site vitrine apparaîtront ici dès les premières visites (pays, ville, pages consultées)." /></div>
          @endif
        </x-panel>

        @if ($retards->isNotEmpty())
          <x-panel title="Paiements en retard" :p0="true">
            <x-slot:tools><a class="btn btn-quiet btn-sm" href="{{ route('admin.finances', ['vue' => 'retards']) }}" wire:navigate>Relancer</a></x-slot:tools>
            @foreach ($retards->take(5) as $r)
              <a class="row-item text-decoration-none" href="{{ route('admin.etudiant', $r['s']) }}" wire:navigate><x-photo-etudiant :s="$r['s']" /><div class="ri-main"><div class="ri-t">{{ $r['s']->user->name }}</div><x-tag-eligibilite :s="$r['s']" /><div class="ri-s mono">{{ $r['s']->matricule }}</div></div><b class="text-danger small">{{ $m($r['late']) }}</b></a>
            @endforeach
          </x-panel>
        @endif

        @if ($activites->isNotEmpty())
          <x-panel title="Activité récente" :p0="true">
            <x-slot:tools><a class="btn btn-quiet btn-sm" href="{{ route('admin.audit') }}" wire:navigate>Journal</a></x-slot:tools>
            @foreach ($activites as $a)
              <div class="row-item py-2">
                <span class="ini" style="width:30px;height:30px;font-size:10px">{{ $a->user?->initials() ?? 'EVC' }}</span>
                <div class="ri-main"><div class="ri-s" style="white-space:normal"><b>{{ $a->user?->name ?? 'Système' }}</b> · {{ $a->action }}@if ($a->subject)<span class="muted"> — {{ str($a->subject)->limit(60) }}</span>@endif</div></div>
                <span class="small muted text-nowrap">{{ $a->created_at->diffForHumans(short: true) }}</span>
              </div>
            @endforeach
          </x-panel>
        @endif
      </div>
    </div>
  </div>
</div>
