<div>
  <a class="btn btn-primary d-sm-none mb-3" href="{{ route('admin.actualite.nouvelle') }}" wire:navigate><i class="fa-solid fa-pen-nib"></i>Rédiger un article</a>
  @if ($tous->isNotEmpty())
    @php($nb = fn ($v) => number_format($v, 0, ',', ' '))
    <div class="stat-grid mb-3">
      <x-kpi label="Vues de la semaine" :value="$nb($vues['semaine'])" icon="fa-calendar-week" tone="cor" :sub="'Du '.$vues['lundi']->translatedFormat('j M').' au '.$vues['lundi']->copy()->addDays(6)->translatedFormat('j M').', contre '.$nb($vues['semaineAvant']).' la semaine dernière'" />
      <x-kpi label="Vues du mois" :value="$nb($vues['mois'])" icon="fa-calendar-days" tone="ok" :sub="ucfirst(now()->translatedFormat('F Y')).($vues['moisAvant'] !== null ? ', contre '.$nb($vues['moisAvant']).' le mois dernier' : '')" />
      <x-kpi label="Lecteurs" :value="number_format($tous->sum('views'), 0, ',', ' ')" icon="fa-eye" tone="info" sub="toutes actualités confondues" />
      <x-kpi label="La plus lue" :value="number_format((int) $tous->max('views'), 0, ',', ' ')" icon="fa-fire" tone="cor" :sub="\Illuminate\Support\Str::limit($tous->sortByDesc('views')->first()->title, 48)" />
    </div>
    @php($titrePeriode = ['semaine' => 'de la semaine', 'precedente' => 'de la semaine dernière', '30' => 'des 30 derniers jours', '90' => 'des 90 derniers jours'][$p])
    @php($semaine = ! is_numeric($p))
    @php($maxJour = max(1, $stats['jours']->max('n')))
    <section class="as-bloc" wire:loading.class="wire-loading" wire:target="periode">
      <div class="as-tete"><h2>Lecture des articles</h2>
        <div class="btn-group" role="group" aria-label="Période">@foreach (['semaine' => 'Cette semaine', 'precedente' => 'Semaine dernière', '30' => '30 jours', '90' => '90 jours'] as $j => $l)<button type="button" class="btn btn-sm {{ $p === (string) $j ? 'btn-primary' : 'btn-quiet' }}" wire:click="$set('periode', '{{ $j }}')" aria-pressed="{{ $p === (string) $j ? 'true' : 'false' }}">{{ $l }}</button>@endforeach</div></div>
      <div class="as-grille">
        <div class="as-carte as-large"><h3>Articles lus par jour</h3><p>{{ $stats['total'] }} lecture{{ $stats['total'] > 1 ? 's' : '' }} {{ $semaine ? 'du lundi '.$stats['jours']->first()->date->translatedFormat('j F').' au dimanche '.$stats['jours']->last()->date->translatedFormat('j F') : 'sur la période' }}{{ ($ajd = $stats['jours']->first(fn ($j) => $j->date->isToday())) ? ', dont '.$ajd->n.' aujourd’hui' : '' }}</p>
          <ol class="as-barres {{ $semaine ? '' : 'dense' }}">@foreach ($stats['jours'] as $j)<li title="{{ $j->date->translatedFormat('l j F') }} : {{ $j->n }} lecture{{ $j->n > 1 ? 's' : '' }}"><b>{{ $j->date->isFuture() ? '' : $j->n }}</b><i style="height:{{ $j->n ? max(4, round(100 * $j->n / $maxJour)) : 0 }}%"></i><span>{{ $semaine ? $j->date->translatedFormat('D j') : ($loop->index % ($p === '30' ? 7 : 15) === 0 ? $j->date->translatedFormat('j M') : '') }}</span></li>@endforeach</ol></div>
        @foreach ([['Les plus lus '.$titrePeriode, $stats['articles']->take(5)->map(fn ($x) => [$x->article, $x->n]), 'Aucune lecture sur cette période.'], ['Les plus lus depuis le début', $parus->sortByDesc('views')->take(5)->map(fn ($x) => [$x, $x->views]), 'Aucune lecture pour le moment.']] as [$titre, $liste, $vide])
          <div class="as-carte"><h3>{{ $titre }}</h3>
            @if ($liste->isEmpty())<p>{{ $vide }}</p>@else<ol class="as-top">@foreach ($liste as [$x, $n])<li><span class="as-rang">{{ $loop->iteration }}</span><a href="{{ route('site.actualite', $x) }}" target="_blank" rel="noopener">{{ $x->title }}</a><b>{{ number_format($n, 0, ',', ' ') }}<small> lecture{{ $n > 1 ? 's' : '' }}</small></b></li>@endforeach</ol>@endif</div>
        @endforeach
        <div class="as-carte"><h3>Source de lecture des articles</h3>
          @if ($stats['sources']->isEmpty())<p>Aucune lecture sur cette période.</p>@else<ul class="as-sources">@foreach ($stats['sources']->take(8) as $nom => $n)<li><div><span>{{ $nom }}</span><b>{{ $n }}<small> · {{ round(100 * $n / $stats['total']) }} %</small></b></div><i style="--w:{{ round(100 * $n / $stats['total'], 1) }}%"></i></li>@endforeach</ul>
          <p class="mt-3 mb-0">« {{ \App\Support\StatsArticles::DIRECT }} » : adresse tapée, favori, ou lien ouvert depuis une application comme WhatsApp, qui ne transmet pas sa provenance.</p>@endif</div>
        <div class="as-carte"><h3>Articles publiés par jour</h3><p>{{ ($auj = $parus->filter(fn ($x) => $x->published_at->isToday())->count()) ?: 'Aucun' }} article{{ $auj > 1 ? 's' : '' }} aujourd’hui, {{ $parus->filter(fn ($x) => $x->published_at->gte(today()->startOfWeek(\Carbon\CarbonInterface::MONDAY)))->count() }} cette semaine, {{ $parus->filter(fn ($x) => $x->published_at->isSameMonth(now()))->count() }} ce mois-ci</p>
          <ul class="as-pub">@foreach ($parJour as $jour => $liste)<li><div><b>{{ ucfirst(\Illuminate\Support\Carbon::parse($jour)->translatedFormat('l j F Y')) }}</b><span>{{ $liste->count() }} article{{ $liste->count() > 1 ? 's' : '' }}</span></div>@foreach ($liste as $x)<a href="{{ route('admin.actualite.modifier', $x->id) }}" wire:navigate>{{ $x->title }}</a>@endforeach</li>@endforeach</ul></div>
      </div>
      <p class="small muted mt-2 mb-0">Une vue, ou lecture : un visiteur, un article, un jour. L’équipe, les étudiants connectés et les robots reconnus ne sont pas comptés. Ce suivi par jour a commencé le 29 novembre 2026 ; « depuis le début » reprend le compteur de lecteurs de chaque article.</p>
    </section>
    <h2 class="as-liste-t">Tous les articles</h2>
    <div class="an-filtres">
      <div class="pe-tabs" role="group" aria-label="Filtrer les articles">
        @foreach ($groupes as $cle => [$nom, $liste])<button type="button" wire:click="$set('etat', '{{ $cle }}')" aria-pressed="{{ $etat === $cle ? 'true' : 'false' }}">{{ $nom }} <span class="muted">{{ $liste->count() }}</span></button>@endforeach
      </div>
      <input type="search" class="form-control" wire:model.live.debounce.300ms="q" placeholder="Rechercher un article" aria-label="Rechercher un article">
    </div>
  @endif
  <x-panel :p0="true">
    @forelse ($items as $x)
      <div class="row-item" wire:key="article-{{ $x->id }}">
        @if ($x->cover)<img src="{{ $x->cover }}" alt="" class="an-vignette" loading="lazy">@else<span class="an-vignette"><i class="fa-solid fa-image" aria-hidden="true"></i></span>@endif
        <div class="ri-main"><div class="ri-t"><a class="an-titre" href="{{ route('admin.actualite.modifier', $x->id) }}" wire:navigate>{{ $x->title }}</a> @if ($x->featured)<x-pill tone="acc" nodot>À la une</x-pill>@endif @if (! $x->published_at)<x-pill tone="warn">Brouillon</x-pill>@elseif ($x->published_at->isFuture())<x-pill tone="info">Programmé</x-pill>@endif</div><div class="ri-s">{{ $x->category }} · {{ ! $x->published_at ? 'modifié le '.$x->updated_at?->translatedFormat('j M Y') : ($x->published_at->isFuture() ? 'paraîtra le '.$x->published_at->translatedFormat('j M Y à H:i') : 'publiée le '.$x->published_at->translatedFormat('j M Y')) }} @if ($x->newsletter_sent_at)· <i class="fa-solid fa-paper-plane"></i> newsletter envoyée le {{ $x->newsletter_sent_at->translatedFormat('j M Y') }}@endif</div></div>
        @if ($x->dejaParue())<span class="news-readers" title="Lecteurs uniques : une visite par personne et par session, robots et équipe exclus"><i class="fa-solid fa-eye"></i><b>{{ number_format($x->views, 0, ',', ' ') }}</b> lecteur{{ $x->views > 1 ? 's' : '' }}</span>@endif
        @if ($x->published_at && ! $x->published_at->isFuture())<a class="btn btn-quiet btn-sm btn-icon" href="{{ route('site.actualite', $x) }}" target="_blank" rel="noopener" aria-label="Voir sur le site"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>@endif
        <a class="btn btn-quiet btn-sm btn-icon" href="{{ route('admin.actualite.modifier', $x->id) }}" wire:navigate aria-label="Modifier"><i class="fa-solid fa-pen"></i></a>
        <button class="btn btn-quiet btn-sm btn-icon" wire:click="supprimer({{ $x->id }})" wire:confirm="Supprimer cette actualité ?" aria-label="Supprimer"><i class="fa-solid fa-trash-can"></i></button>
      </div>
    @empty
      <div class="p-4"><x-empty :title="$tous->isEmpty() ? 'Aucune actualité' : 'Aucun article ne correspond'" /></div>
    @endforelse
  </x-panel>
</div>
