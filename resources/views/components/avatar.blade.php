@props(['src' => null, 'name' => '', 'size' => 38, 'alt' => null, 'liste' => false])
{{-- « liste » : taille unique des photos dans toutes les listes de profils de l'administration (.ini-liste). --}}
@php($initials = collect(preg_split('/\s+/', trim($name)))->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode(''))
<span {{ $attributes->merge($liste ? ['class' => 'ini ini-liste'] : ['class' => 'ini', 'style' => "width:{$size}px;height:{$size}px;flex:none"]) }}>@if ($src)<img src="{{ $src }}" alt="{{ $alt ?? $name }}" loading="lazy" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">@else{{ $initials ?: '?' }}@endif</span>
