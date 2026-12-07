<div style="max-width:760px" class="stack">
  <x-panel title="Coordonnées de l'école" sub="Utilisées sur le site, dans les e-mails et sur les documents PDF">
    <form wire:submit="enregistrer" class="d-flex flex-column gap-3">
      @foreach ($labels as $k => [$label])
        @continue (in_array($k, ['ga4_measurement_id', 'meta_pixel_id']))
        <div><label class="form-label" for="s-{{ $k }}">{{ $label }}</label><input class="form-control @error('values.'.$k) is-invalid @enderror" id="s-{{ $k }}" wire:model="values.{{ $k }}">@error('values.'.$k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      @endforeach
      <div><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i>Enregistrer</button></div>
    </form>
  </x-panel>
  <x-panel title="Mesure d'audience" sub="Renseignez les identifiants pour activer le suivi : le bandeau de consentement s'affiche automatiquement et les outils ne se chargent qu'après accord du visiteur.">
    <form wire:submit="enregistrer" class="d-flex flex-column gap-3">
      <div><label class="form-label" for="s-ga4_measurement_id">{{ $labels['ga4_measurement_id'][0] }}</label><input class="form-control @error('values.ga4_measurement_id') is-invalid @enderror" id="s-ga4_measurement_id" wire:model="values.ga4_measurement_id" placeholder="G-XXXXXXXXXX">@error('values.ga4_measurement_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      <div><label class="form-label" for="s-meta_pixel_id">{{ $labels['meta_pixel_id'][0] }}</label><input class="form-control @error('values.meta_pixel_id') is-invalid @enderror" id="s-meta_pixel_id" wire:model="values.meta_pixel_id" placeholder="1234567890123456">@error('values.meta_pixel_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      <p class="small muted mb-0">Événements suivis : <code>generate_lead</code> (préinscription), <code>whatsapp_click</code>. Le suivi interne (<a href="{{ route('admin.audience') }}" wire:navigate>Audience</a>) reste actif indépendamment de ces outils.</p>
      <div><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i>Enregistrer</button></div>
    </form>
  </x-panel>
</div>
