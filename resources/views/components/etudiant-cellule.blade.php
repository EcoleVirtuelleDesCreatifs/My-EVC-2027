@props(['s', 'sous' => null])
{{-- Étudiant dans un tableau : photo, nom, matricule (ou entreprise) et étiquette d'éligibilité. --}}
<div {{ $attributes->merge(['class' => 'd-flex align-items-center gap-3']) }}><x-photo-etudiant :s="$s" /><div class="min-w-0">@can('admin.etudiants')<a class="link-plain" href="{{ route('admin.etudiant', $s) }}" wire:navigate>{{ $s->user->name }}</a>@else<b>{{ $s->user->name }}</b>@endcan<div class="small muted{{ $sous === null ? ' mono' : '' }}">{{ $sous ?? $s->matricule }}</div><x-tag-eligibilite :s="$s" /></div></div>
