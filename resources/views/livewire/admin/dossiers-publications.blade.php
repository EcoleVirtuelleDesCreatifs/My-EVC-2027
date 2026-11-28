<div>
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom ou matricule…" wire:model.live.debounce.300ms="q" aria-label="Rechercher un étudiant"></label>
    <select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($catalogue as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>
    <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" id="dpActifs" wire:model.live="actifsSeulement"><label class="form-check-label small" for="dpActifs">Comptes actifs</label></div>
  </div>

  @forelse ($sections as $sec)
    <section class="mb-4">
      <header class="d-flex align-items-center justify-content-between gap-2 mb-2 pb-2" style="border-bottom:1px solid var(--line,#e5e7eb)">
        <div class="d-flex align-items-center gap-2 min-w-0"><x-fchip :code="$sec['f']->code" /><h2 class="h5 mb-0 text-truncate">{{ $sec['f']->name }}</h2></div>
        <span class="badge text-bg-secondary flex-shrink-0">{{ $sec['students']->count() }} étudiant{{ $sec['students']->count() > 1 ? 's' : '' }}</span>
      </header>
      <x-panel :p0="true">
        @foreach ($sec['students'] as $s)
          @php($pubs = $s->assignments->sortByDesc('submitted_at'))
          <div class="row-item" style="align-items:flex-start">
            <span class="ini ini-0" style="width:38px;height:38px;font-size:12px">@if ($s->photoUrl())<img src="{{ $s->photoUrl() }}" alt="Photo de {{ $s->user->name }}" loading="lazy" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">@else{{ $s->user->initials() }}@endif</span>
            <div class="ri-main">
              <div class="ri-t">{{ $s->user->name }} <span class="mono small muted">{{ $s->matricule }}</span></div>
              <div class="ri-s d-flex flex-wrap align-items-center gap-2">
                <span>@if ($s->cv_path)<a href="{{ route('fichier.dossier', [$s, 'cv']) }}"><i class="fa-solid fa-file-arrow-down me-1"></i>CV</a>@else<span class="muted"><i class="fa-regular fa-file me-1"></i>CV</span>@endif
                · @if ($s->lm_path)<a href="{{ route('fichier.dossier', [$s, 'lm']) }}"><i class="fa-solid fa-file-arrow-down me-1"></i>Lettre</a>@else<span class="muted"><i class="fa-regular fa-file me-1"></i>Lettre</span>@endif
                · @if ($s->biography)<i class="fa-solid fa-circle-check text-success me-1"></i>Bio renseignée @else<span class="muted"><i class="fa-regular fa-circle me-1"></i>Pas de bio</span>@endif</span>
              </div>
              @if ($s->biography || $pubs->isNotEmpty())
                <details class="mt-1" style="font-size:.85rem">
                  <summary class="link-evc" style="cursor:pointer">Lire le dossier{{ $pubs->count() ? ' et les '.$pubs->count().' publication'.($pubs->count() > 1 ? 's' : '') : '' }}</summary>
                  @if ($s->biography)<div class="mt-2 p-2 rounded-3" style="background:var(--soft,#f8f9fc)"><b class="small">Biographie</b><p class="small muted mb-0 mt-1" style="white-space:pre-line">{{ $s->biography }}</p></div>@endif
                  @foreach ($pubs as $p)
                    @php($sub = $p->submissions->first())
                    <div class="mt-2 p-2 rounded-3" style="background:var(--soft,#f8f9fc)">
                      <div class="d-flex align-items-center gap-2 flex-wrap"><b class="small">{{ $p->project->title }}</b><x-pill :tone="$p->showcased ? 'info' : 'mute'">{{ $p->showcased ? 'Publiée' : 'Masquée' }}</x-pill><small class="muted">{{ $p->submitted_at?->translatedFormat('j M Y') }}</small></div>
                      @if ($sub?->message)<p class="small muted mb-1 mt-1">{{ $sub->message }}</p>@endif
                      <div class="d-flex flex-wrap gap-2 mt-1">
                        @foreach ($p->submissions->flatMap->files as $f)
                          @php($isImg = \App\Support\Portfolio::isImage($f))
                          <a class="btn btn-quiet btn-sm py-0 px-2 small" href="{{ $isImg ? route('fichier.depot.apercu', $f) : route('fichier.depot', $f) }}" @if ($isImg) target="_blank" @endif><i class="fa-solid {{ $isImg ? 'fa-eye' : 'fa-download' }} me-1"></i>{{ str($f->original_name)->limit(28) }}</a>
                        @endforeach
                        @foreach (($sub?->links ?? []) as $l)<a class="btn btn-quiet btn-sm py-0 px-2 small" href="{{ $l }}" target="_blank" rel="noopener"><i class="fa-solid fa-link me-1"></i>{{ str(parse_url($l, PHP_URL_HOST) ?: $l)->limit(28) }}</a>@endforeach
                      </div>
                    </div>
                  @endforeach
                </details>
              @endif
            </div>
            <x-pill :tone="$pubs->count() ? 'info' : 'mute'">{{ $pubs->count() }} publication{{ $pubs->count() > 1 ? 's' : '' }}</x-pill>
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.etudiant.dossier', $s) }}" wire:navigate title="Voir son dossier pro comme l'étudiant"><i class="fa-solid fa-id-card-clip"></i>Dossier</a>
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.etudiant.publications', $s) }}" wire:navigate title="Voir ses publications comme l'étudiant"><i class="fa-solid fa-images"></i>Publications</a>
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.portfolio', $s) }}" wire:navigate><i class="fa-solid fa-swatchbook"></i>Portfolio</a>
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.etudiant', $s) }}" wire:navigate><i class="fa-solid fa-user"></i>Fiche</a>
          </div>
        @endforeach
      </x-panel>
    </section>
  @empty
    <x-empty title="Aucun étudiant à afficher" text="Aucun étudiant ne correspond à ce filtre." />
  @endforelse
</div>
