@props(['x'])
{{-- Tableau de bord : résumé, le détail est sur la page « EVC en chiffres ». --}}
<a class="sg-resume" href="{{ route('admin.chiffres') }}" wire:navigate><h2>EVC en chiffres</h2>
  <dl>@foreach (['projets' => 'projets', 'etudiants' => 'étudiants', 'pays' => 'pays', 'certificats' => 'certificats'] as $k => $l)<div><dd>{{ number_format($k === 'pays' ? $x['pays']->count() : $x[$k], 0, ',', ' ') }}</dd><dt>{{ $l }}</dt></div>@endforeach</dl><span>Voir le détail<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></span></a>
