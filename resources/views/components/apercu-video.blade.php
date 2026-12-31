@props(['v'])
{{-- Vignette d'une vidéo : image YouTube, ou première image du fichier hébergé. Un clic l'ouvre en grand. --}}
<button type="button" {{ $attributes->merge(['class' => 'ap-video']) }} wire:click="visionner({{ $v->id }})" aria-label="Regarder « {{ $v->title }} »" title="Regarder la vidéo">
  <span wire:ignore wire:key="ap-{{ $v->id }}-{{ $v->updated_at?->timestamp }}">
    @if ($id = $v->youtubeId())<img src="https://i.ytimg.com/vi/{{ $id }}/mqdefault.jpg" alt="" loading="lazy" referrerpolicy="no-referrer">
    @elseif ($v->path)<video muted playsinline preload="none" x-data x-intersect.once="$el.preload = 'metadata'; $el.src = '{{ route('fichier.video', $v) }}#t=3'" tabindex="-1"></video>
    @endif
  </span>
  <i class="fa-solid fa-play" aria-hidden="true"></i>
  @if ($v->duration_min)<small>{{ $v->durationLabel() }}</small>@endif
</button>
