@props(['s'])
{{-- Étiquette d'éligibilité, avec le nombre de conditions remplies ; ce qui manque se lit au survol. --}}
@if ($r = $s->repereCourt())
<div {{ $attributes->merge(['class' => 'tag-elig']) }}><x-pill :tone="$r['ton']" :nodot="true" class="tag-test" title="{{ $r['manque'] ? 'Il reste : '.implode(', ', $r['manque']) : $r['libelle'] }}"><i class="fa-solid {{ $r['icone'] }}"></i>{{ $r['libelle'] }}@if ($r['etat'] === 'encours') {{ $r['ok'] }}/{{ $r['total'] }}@endif</x-pill></div>
@endif
