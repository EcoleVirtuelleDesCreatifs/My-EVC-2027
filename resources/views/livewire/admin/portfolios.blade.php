<div>
  <div class="stat-grid mb-4">
    <x-kpi label="Portfolios" :value="$totals['portfolios']" icon="fa-swatchbook" tone="cor" sub="étudiants avec au moins un projet validé" />
    <x-kpi label="Projets validés" :value="$totals['projets']" icon="fa-circle-check" tone="ok" sub="dans ces portfolios" />
  </div>

  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom ou matricule…" wire:model.live.debounce.300ms="q" aria-label="Rechercher un étudiant"></label>
    <select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>
    <select class="form-select" wire:model.live="tri" aria-label="Trier"><option value="formation">Par formation</option><option value="recents">Validations récentes</option><option value="projets">Plus de projets validés</option><option value="nom">Nom (A → Z)</option></select>
    <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" id="pfAvec" wire:model.live="avecProjets"><label class="form-check-label small" for="pfAvec">Avec projets validés</label></div>
  </div>

  @if ($items->isEmpty())
    <x-empty title="Aucun portfolio à afficher" text="Les portfolios se remplissent automatiquement à chaque projet validé par l’équipe pédagogique." />
  @elseif ($tri === 'formation')
    @foreach ($groupes as $g)
      <section class="mb-4">
        <header class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2" style="border-bottom:1px solid var(--line,#e5e7eb)">
          <div class="d-flex align-items-center gap-2 min-w-0"><x-fchip :code="$g['formation']->code" /><h2 class="h5 mb-0 text-truncate">{{ $g['formation']->name }}</h2></div>
          <span class="badge text-bg-secondary flex-shrink-0">{{ $g['students']->count() }} portfolio{{ $g['students']->count() > 1 ? 's' : '' }}</span>
        </header>
        <div class="pfl-grid">
          @foreach ($g['students'] as $s)
            @include('livewire.admin._carte-portfolio', ['s' => $s, 'key' => $g['formation']->id.'-'.$s->id])
          @endforeach
        </div>
      </section>
    @endforeach
  @else
    <div class="pfl-grid">
      @foreach ($items as $s)
        @include('livewire.admin._carte-portfolio', ['s' => $s, 'key' => $s->id])
      @endforeach
    </div>
    <div class="mt-3">{{ $items->links() }}</div>
  @endif
</div>
