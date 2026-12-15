@props(['name', 'size' => 0, 'note' => null, 'off' => false])
@php($format = \App\Models\ProjectFile::format($name))
<li {{ $attributes->merge(['class' => 'pf-item'.($off ? ' is-off' : '')]) }}>
  <span class="pf-icon" aria-hidden="true"><i class="fa-solid {{ $format['icon'] }}"></i></span>
  <span class="pf-main"><b class="pf-name">{{ $name }}</b><span class="pf-meta">{{ $format['label'] }} · {{ \App\Models\ProjectFile::humanSize((int) $size) }}@if ($note) · <span class="pf-note">{{ $note }}</span>@endif</span></span>
  {{ $slot }}
</li>
