@props(['k', 'type' => 'text', 'aide' => null, 'mode' => 'text'])
@php([$label, $max, $requis] = \App\Models\Convention::CHAMPS[$k])
<div {{ $attributes }}>
  <label class="form-label" for="cv-{{ $k }}">{{ $label }}@if (! $requis && ! in_array($k, ['lieu', 'transport'])) <span class="small muted">(facultatif)</span>@endif</label>
  @if ($type === 'textarea')
    <textarea class="form-control @error('infos.'.$k) is-invalid @enderror" id="cv-{{ $k }}" rows="3" maxlength="{{ $max }}" wire:model.blur="infos.{{ $k }}"></textarea>
  @else
    <input class="form-control @error('infos.'.$k) is-invalid @enderror" id="cv-{{ $k }}" type="{{ $type }}" @if ($type === 'date') wire:model.change="infos.{{ $k }}" @else inputmode="{{ $mode }}" maxlength="{{ $max }}" wire:model.blur="infos.{{ $k }}" @endif>
  @endif
  @error('infos.'.$k)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
  @if ($aide)<div class="small muted mt-1">{{ $aide }}</div>@endif
</div>
