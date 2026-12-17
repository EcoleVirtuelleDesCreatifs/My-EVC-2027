@php($adm = auth()->user()->space() !== 'formateur')
<nav class="reco-tabs" aria-label="RECO 60">
  @foreach (['suivi' => 'Suivi', 'entreprises' => 'Entreprises', 'taches' => 'Tâches', 'pointage' => 'Pointage'] as $k => $l)
    @continue($k === 'entreprises' && ! $adm)
    @if ($k === 'entreprises')<a href="{{ route('admin.reco.entreprises') }}" wire:navigate class="{{ $actif === $k ? 'on' : '' }}" @if ($actif === $k) aria-current="page" @endif>{{ $l }}</a>
    @elseif ($actif === 'entreprises')<a href="{{ route('admin.reco', $k === 'suivi' ? [] : ['vue' => $k]) }}" wire:navigate>{{ $l }}</a>
    @else<button type="button" class="{{ $actif === $k ? 'on' : '' }}" wire:click="voir('{{ $k }}')" @if ($actif === $k) aria-current="page" @endif>{{ $l }}</button>@endif
  @endforeach
</nav>
