{{-- Grille de notation : $bareme, $champ (propriété Livewire) --}}
<div class="exc-grid">
  @foreach ($bareme as $k => [$libelle, $max])
    <div><label class="form-label" for="{{ $champ }}-{{ $k }}">{{ $libelle }} <span class="muted">/ {{ $max }}</span></label>
      <input class="form-control @error($champ.'.'.$k) is-invalid @enderror" type="number" inputmode="numeric" min="0" max="{{ $max }}" id="{{ $champ }}-{{ $k }}" wire:model="{{ $champ }}.{{ $k }}">
      @error($champ.'.'.$k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
  @endforeach
</div>
