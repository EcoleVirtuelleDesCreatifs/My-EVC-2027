@props(['v'])
@if ($html = \App\Support\TexteRiche::nettoyer($v))<div {{ $attributes->merge(['class' => 'project-brief reco-texte']) }}>{!! $html !!}</div>@endif
