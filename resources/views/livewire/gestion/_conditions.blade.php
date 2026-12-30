@php($R = \App\Support\Excellence::class)
@php([$cl, $ct] = $R::COULEURS[$b['couleur']])
<div class="exc-head"><x-pill :tone="$ct">{{ $cl }}</x-pill>@if ($b['score'] !== null)<b>{{ str_replace('.', ',', $b['score']) }}/100</b><span class="muted small">{{ $b['pret'] || $b['dossier']?->decision === 'certifie' ? $b['mention'] : 'score provisoire' }}</span>@if ($b['pret'] && $b['score'] >= $R::SEUIL_TALENT)<x-pill tone="ok" nodot>Label EVC Talent possible</x-pill>@endif @endif</div>
@if ($b['alertes'])<p class="small mb-2">{{ implode(' · ', $b['alertes']) }}</p>@endif
<ul class="exc-cond">
  @foreach ($b['conditions'] as [$l, $ok, $detail])
    <li class="{{ $ok ? 'is-ok' : '' }}"><i class="fa-solid {{ $ok ? 'fa-circle-check' : 'fa-circle' }}" aria-hidden="true"></i><span><b>{{ $l }}</b><span class="visually-hidden">{{ $ok ? ' : rempli' : ' : à faire' }}</span>@if ($detail)<small>{{ $detail }}</small>@endif</span></li>
  @endforeach
</ul>
<div class="exc-notes">@foreach ($R::POIDS as $k => [$l, $p])<div><span>{{ $l }} <small class="muted">{{ $p }} %</small></span><x-bar :pct="$b['notes'][$k] ?? 0" /><b>{{ $b['notes'][$k] !== null ? str_replace('.', ',', $b['notes'][$k]) : '—' }}</b></div>@endforeach</div>
