@props(['s'])
{{-- Photo d'un étudiant dans l'administration : taille commune et repère d'éligibilité au certificat. --}}
@php($r = $s->repereCourt())
<span {{ $attributes->merge(['class' => 'et-photo']) }}><x-avatar liste :src="$s->photoUrl()" :name="$s->user->name" />@if ($r)<span class="rep rep-{{ $r['etat'] }}" title="{{ $r['libelle'] }}"><i class="fa-solid {{ $r['icone'] }}" aria-hidden="true"></i></span>@endif</span>
