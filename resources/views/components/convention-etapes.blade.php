@props(['convention' => null])
<ol class="cv-steps">
  @foreach (\App\Models\Convention::etapes($convention) as $i => [$label, $sub, $etat])
    <li class="is-{{ $etat }}" @if (in_array($etat, ['now', 'bad'])) aria-current="step" @endif>
      <span class="cv-dot">@if ($etat === 'done')<i class="fa-solid fa-check"></i>@elseif ($etat === 'bad')<i class="fa-solid fa-exclamation"></i>@else{{ $i + 1 }}@endif</span>
      <span class="cv-txt"><b>{{ $label }}</b><small>{{ $sub }}</small></span>
    </li>
  @endforeach
</ol>
