@props(['x'])
{{-- Tableau de bord : bilan depuis 2022 et accès direct à chaque période ; le détail est sur la page « EVC en chiffres ». --}}
@php($e = \App\Support\StatsGlobales::ecole())
<section class="sg-resume" aria-label="EVC en chiffres"><h2><a href="{{ route('admin.chiffres') }}" wire:navigate>EVC en chiffres</a><small>Depuis {{ $e['depuis'] }}</small></h2>
  <dl>@foreach (['apprenants' => $e['apprenants'], 'pays' => $e['pays'], 'continents' => count($e['continents']), 'projets' => $e['projets'], 'certificats' => $e['certificats']] as $l => $v)<div><dd>{{ number_format($v, 0, ',', ' ') }}</dd><dt>{{ $l }}</dt></div>@endforeach</dl>
  <nav aria-label="Voir par période">@foreach ([now()->format('Y-m') => 'Ce mois', '3m' => '3 mois', '6m' => '6 mois', now()->format('Y') => now()->format('Y')] as $c => $l)<a href="{{ route('admin.chiffres', ['periode' => $c]) }}" wire:navigate>{{ $l }}</a>@endforeach</nav></section>
