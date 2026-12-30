@props(['r', 'size' => '', 'got' => false, 'prix' => false])
{{-- Un livre de la bibliothèque : couverture, tranche, pages. Taille : '' (étagère), 'lg' (fiche), 'xs' (vignette). --}}
@php([$c, $a] = $r->cover())
@if ($r->cover_image && $size === 'xs')
  <span class="book bk-xs bk-photo" aria-hidden="true"><img src="{{ $r->cover_image }}" alt="" loading="lazy"></span>
@elseif ($size === 'xs')
  <span class="book bk-xs bk-{{ $r->category }}" style="--c:{{ $c }};--a:{{ $a }}" aria-hidden="true"><i class="fa-solid {{ $r->icon() }}"></i></span>
@else
  @php([$w, $h] = $r->bookSize())
  @if ($r->cover_image)
  <span class="book bk-photo {{ $size ? 'bk-'.$size : '' }}" style="{{ $size ? '' : "--w:{$w}px;--h:{$h}px;" }}--c:{{ $c }};--a:{{ $a }}">
    <img src="{{ $r->cover_image }}" alt="Couverture : {{ $r->title }}" loading="lazy">
    @if ($prix)<span class="bk-prix">{{ $r->prixAffiche() }}</span>@elseif ($r->isNew())<span class="bk-new">Nouveau</span>@endif
    @if ($got)<span class="bk-mark" title="Dans mon étagère"><i class="fa-solid fa-check"></i></span>@endif
  </span>
  @else
  <span class="book bk-{{ $r->category }} {{ $size ? 'bk-'.$size : '' }}" style="{{ $size ? '' : "--w:{$w}px;--h:{$h}px;" }}--c:{{ $c }};--a:{{ $a }}">
    <span class="bk-band"></span><span class="bk-k">{{ $r->kicker() }}</span>
    @switch($r->category)
      @case('logiciels')<span class="bk-art"><i class="fa-solid fa-laptop-code"></i></span>@break
      @case('polices')<span class="bk-art bk-aa">Aa</span>@break
      @case('tutos')<span class="bk-art bk-play"><i class="fa-solid fa-play"></i></span>@break
      @case('graphiques')<span class="bk-art bk-shapes"><i></i><i></i><i></i></span>@break
    @endswitch
    <span class="bk-t">{{ $r->coverTitle() }}</span>
    <span class="bk-f"><span>{{ $r->formationCode() }}</span><span>{{ $r->isExternal() ? 'Web' : explode(' · ', $r->format)[0] }}</span></span>
    @if ($prix)<span class="bk-prix">{{ $r->prixAffiche() }}</span>@elseif ($r->isNew())<span class="bk-new">Nouveau</span>@endif
    @if ($got)<span class="bk-mark" title="Téléchargé"><i class="fa-solid fa-check"></i></span>@endif
  </span>
  @endif
@endif
