@props(['s', 'complet' => false])
{{-- Éligibilité au certificat, formation par formation. Même calcul que la page Certificats (Student::certificationChecks). --}}
<div {{ $attributes->merge(['class' => 'elig']) }}>
  @forelse ($s->formations as $f)
    @php($e = $s->eligibilite($f))
    <div class="elig-f">
      <div class="d-flex flex-wrap align-items-center gap-2">@if ($s->formations->count() > 1 || $complet)<x-fchip :code="$f->code" />@endif
        <x-pill :tone="$e['ton']" :nodot="true" class="tag-test"><i class="fa-solid {{ $e['icone'] }}"></i>{{ $e['libelle'] }}</x-pill></div>
      @if ($e['etat'] === 'encours')
        <div class="elig-bar" role="img" aria-label="{{ $e['ok'] }} conditions remplies sur {{ $e['total'] }}"><i style="width:{{ round($e['ok'] / max(1, $e['total']) * 100) }}%"></i></div>
        <div class="small">{{ $e['ok'] }} condition{{ $e['ok'] > 1 ? 's' : '' }} sur {{ $e['total'] }}</div>
      @endif
      @if ($complet && $e['checks'])
        <ul class="elig-l">@foreach ($e['checks'] as $l => $ok)<li class="{{ $ok ? 'ok' : 'non' }}"><i class="fa-solid {{ $ok ? 'fa-circle-check' : 'fa-circle-xmark' }}" aria-hidden="true"></i>{{ $l }}<span class="visually-hidden">{{ $ok ? ' : rempli' : ' : manquant' }}</span></li>@endforeach</ul>
      @elseif ($e['manque'])
        <details class="small"><summary>Ce qui manque</summary><ul class="elig-l">@foreach ($e['manque'] as $l)<li class="non"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>{{ $l }}</li>@endforeach</ul></details>
      @endif
    </div>
  @empty
    <span class="small muted">Aucune formation</span>
  @endforelse
</div>
