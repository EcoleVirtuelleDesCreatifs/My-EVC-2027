@props(['convention'])
<ol class="cv-log">
  @foreach ($convention->events as $e)
    <li class="t-{{ \App\Models\Convention::STATUSES[$e->status][1] ?? 'mute' }}">
      <b>{{ $e->title }}</b>
      <small>{{ $e->created_at->translatedFormat('j F Y à H\hi') }}@if ($e->user) · {{ $e->user_id === $convention->student->user_id ? $e->user->name : 'EVC, '.$e->user->name }}@endif</small>
      @if ($e->message)<p>{{ $e->message }}</p>@endif
    </li>
  @endforeach
</ol>
