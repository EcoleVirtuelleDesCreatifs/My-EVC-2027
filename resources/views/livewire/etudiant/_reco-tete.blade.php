{{-- Ce qu'il faut faire maintenant, puis l'avancement sur 60 jours. --}}
@php($frise = $p->frise())
@php($etats = $frise->countBy('etat'))
@php($noms = ['present' => ['présent', 'présents'], 'retard' => ['retard', 'retards'], 'absent' => ['absence', 'absences'], 'attente' => ['à confirmer', 'à confirmer']])
@php($heures = rtrim(rtrim(number_format($p->entries->sum('hours'), 1, ',', ' '), '0'), ','))
@php($gain = $co?->pages->map->gain()->filter(fn ($g) => $g !== null))
<section class="rk-tete">
  <div class="rk-now">
    @if ($co)<div class="rk-co">@if ($co->logoUrl())<img src="{{ $co->logoUrl() }}" alt="">@else<span><i class="fa-solid fa-store" aria-hidden="true"></i></span>@endif<div><b>{{ $co->name }}</b><span>avec {{ $co->manager_name }}</span></div></div>@else<div class="rk-co"><div><b>{{ $p->name }}</b></div></div>@endif
    <p class="rk-k">{{ $action['k'] }}</p>
    <h2>{{ $action['t'] }}</h2>
    <p class="rk-s">{{ $action['s'] }}</p>
    <div class="rk-b">
      @isset($action['wire'])<button type="button" class="btn btn-primary btn-lg" wire:click="{{ $action['wire'] }}" wire:loading.attr="disabled"><i class="fa-solid {{ $action['ic'] }}"></i>{{ $action['l'] }}</button>
      @elseif (isset($action['vue']))<button type="button" class="btn btn-primary btn-lg" @click="ouvrir('{{ $action['vue'] }}'); $nextTick(() => document.getElementById('onglet-{{ $action['vue'] }}').scrollIntoView({ block: 'start', behavior: 'smooth' }))"><i class="fa-solid {{ $action['ic'] }}"></i>{{ $action['l'] }}</button>@endisset
      @if ($co && $actif)<a class="btn rk-wa" href="{{ $co->whatsapp() }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i>Écrire à mon responsable</a>@endif
    </div>
  </div>
  <div class="rk-av">
    @if ($co && ! str_contains($p->name, $co->name))<p class="small mb-2"><span class="muted">Projet :</span> <b>{{ $p->name }}</b></p>@endif
    <div class="rk-jour"><b>{{ $p->started_on->isFuture() ? 0 : $p->day() }}</b><span>jour{{ $p->day() > 1 ? 's' : '' }} sur 60<br><span class="muted">fin le {{ $p->endsOn()->translatedFormat('j F Y') }}</span></span></div>
    <div class="rk-frise" role="img" aria-label="Présence sur 60 jours : {{ collect($noms)->filter(fn ($n, $e) => $etats->get($e))->map(fn ($n, $e) => $etats[$e].' '.$n[$etats[$e] > 1 ? 1 : 0])->implode(', ') ?: 'aucun jour pointé' }}">@foreach ($frise as $i => $d)<i class="{{ $d['etat'] }}{{ $d['jour']->isToday() ? ' auj' : '' }}" title="Jour {{ $i + 1 }}, {{ $d['jour']->translatedFormat('j F') }}"></i>@endforeach</div>
    <p class="rk-leg" aria-hidden="true">@forelse (collect($noms)->filter(fn ($n, $e) => $etats->get($e)) as $e => $n)<span><i class="{{ $e }}"></i>{{ $etats[$e] }} {{ $n[$etats[$e] > 1 ? 1 : 0] }}</span>@empty<span>Aucun jour pointé pour l'instant</span>@endforelse</p>
    <dl class="rk-stats">
      <div><dt>Tâches terminées</dt><dd>{{ $p->tasksDone() }}<small> / {{ $p->tasks->count() }}</small></dd></div>
      <div><dt>Heures notées</dt><dd>{{ $heures ?: 0 }}<small> h</small></dd></div>
      @if ($gain?->isNotEmpty())<div><dt>Abonnés gagnés</dt><dd>{{ $gain->sum() >= 0 ? '+' : '−' }}{{ number_format(abs($gain->sum()), 0, ',', ' ') }}</dd></div>@endif
    </dl>
  </div>
</section>
