<div>
  <div class="filters-row mb-3">
    <ul class="nav nav-tabs border-0 flex-grow-1">
      @foreach (\App\Livewire\Admin\Conventions::VUES as $k => $l)
        <li class="nav-item"><button type="button" class="nav-link {{ $vue === $k ? 'active' : '' }}" wire:click="$set('vue','{{ $k }}')">{{ $l }}<span class="tab-n {{ $k === 'traiter' && $counts[$k] ? 'tn-warn' : '' }}">{{ $counts[$k] }}</span></button></li>
      @endforeach
    </ul>
    <a class="btn btn-ghost btn-sm" href="{{ route('admin.convention.modele') }}"><i class="fa-solid fa-file-arrow-down"></i>Modèle vierge</a>
  </div>
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Étudiant, matricule, entreprise, numéro…" wire:model.live.debounce.300ms="q" aria-label="Rechercher"></label>
    <select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $x)<option value="{{ $x->id }}">{{ $x->short_name }}</option>@endforeach</select>
  </div>

  <x-panel :p0="true">
    @if ($rows)
      @forelse ($rows as $c)
        @php([$label, $tone] = \App\Models\Convention::label($c))
        <a class="row-item clickable text-decoration-none cv-row" style="color:inherit" href="{{ route('admin.convention', $c) }}" wire:navigate wire:key="cv-{{ $c->id }}">
          <x-avatar liste :src="$c->student->photoUrl()" :name="$c->student->user->name" />
          <div class="ri-main"><div class="ri-t">{{ $c->student->user->name }} <x-fchip :code="$c->formation->code" /></div>
            <div class="ri-s">{{ $c->company_name ?? 'Entreprise à renseigner' }}@if ($c->starts_on && $c->ends_on) · {{ $c->starts_on->translatedFormat('j M') }} au {{ $c->ends_on->translatedFormat('j M Y') }}@endif @if ($c->number) · <span class="mono">{{ $c->number }}</span>@endif</div></div>
          <x-pill :tone="$tone">{{ $label }}</x-pill><i class="fa-solid fa-chevron-right muted"></i>
        </a>
      @empty
        <div class="p-4"><x-empty :title="$vue === 'traiter' ? 'Rien à traiter' : 'Aucune convention'" :text="$vue === 'traiter' ? 'Les conventions et les rapports déposés par les étudiants arrivent ici.' : null" /></div>
      @endforelse
    @else
      @forelse ($sans as $r)
        <div class="row-item cv-row" wire:key="sans-{{ $r['s']->id }}-{{ $r['f']->id }}"><x-avatar liste :src="$r['s']->photoUrl()" :name="$r['s']->user->name" />
          <div class="ri-main"><div class="ri-t">{{ $r['s']->user->name }} <x-fchip :code="$r['f']->code" /></div><div class="ri-s mono">{{ $r['s']->matricule }}</div></div>
          <button type="button" class="btn btn-ghost btn-sm" wire:click="ouvrirDispense({{ $r['s']->id }}, {{ $r['f']->id }})">Dispenser</button></div>
      @empty
        <div class="p-4"><x-empty title="Tous les étudiants concernés ont commencé leur convention" /></div>
      @endforelse
    @endif
  </x-panel>
  @if ($rows?->hasPages())<div class="mt-3">{{ $rows->links() }}</div>@endif

  @if ($dispenser)
    <x-modal title="Dispenser de stage" icon="fa-file-circle-check">
      <p class="small">La condition de stage sera considérée comme remplie pour la certification. L’étudiant sera prévenu.</p>
      <label class="form-label" for="cvMotif">Motif</label><textarea class="form-control" id="cvMotif" rows="3" wire:model="motif" placeholder="Ex. : expérience professionnelle déjà justifiée"></textarea>
      @error('motif')<div class="small text-danger">{{ $message }}</div>@enderror
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-primary" wire:click="confirmerDispense" wire:loading.attr="disabled">Accorder la dispense</button></x-slot:footer>
    </x-modal>
  @endif
</div>
