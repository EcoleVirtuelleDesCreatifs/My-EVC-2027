@php($size = fn (int $b) => $b >= 1048576 ? number_format($b / 1048576, 1, ',', ' ').' Mo' : max(1, round($b / 1024)).' Ko')
<div class="stack">
  <section class="rp-hero">
    <span class="rp-hero-i"><i class="fa-solid fa-images"></i></span>
    <div>
      <h2>Mes publications</h2>
      <p class="mb-0">Choisissez les travaux affichés dans votre portfolio et publiez vos propres réalisations : affiches, vidéos, documents ou liens. Tout ce qui est visible ici apparaît dans <a href="{{ ($apercu ?? false) ? route('admin.portfolio', $s) : route('etudiant.portfolio') }}" wire:navigate>Mon portfolio</a>.</p>
    </div>
  </section>

  @if ($apercu ?? false)<div class="alert-strip as-info"><i class="fa-solid fa-eye"></i><span>Aperçu administrateur — publications de <b>{{ $s->name }}</b> en lecture seule.</span></div>@endif

  <div class="u-grid u-2-1 align-items-start">
    <div class="stack">
      <x-panel title="Mes travaux validés" :sub="$valides->count().' travail(aux) rendu(s) et validé(s) — affichez ou masquez-les dans votre portfolio'">
        @forelse ($valides as $a)
          <div class="d-flex align-items-center gap-3 py-2 border-bottom">
            <span class="pf-dl-ico c-{{ $a->project->formation->code ?? 'DG' }}"><i class="fa-solid {{ $a->cover ? 'fa-image' : 'fa-file-lines' }}"></i></span>
            <div class="min-w-0 flex-grow-1">
              <b class="d-block text-truncate">{{ $a->project->title }}</b>
              <small class="muted">{{ $a->project->formation->short_name ?? '' }} · validé le {{ $a->validated_at?->translatedFormat('j M Y') }} · {{ $a->submissions->flatMap->files->count() }} fichier(s)</small>
            </div>
            @unless ($apercu ?? false)<div class="form-check form-switch mb-0 flex-shrink-0">
              <input class="form-check-input" type="checkbox" role="switch" id="sw{{ $a->id }}" @checked($a->showcased) wire:click="basculer({{ $a->id }})" aria-label="Afficher {{ $a->project->title }} dans le portfolio">
              <label class="form-check-label small" for="sw{{ $a->id }}">{{ $a->showcased ? 'Publié' : 'Masqué' }}</label>
            </div>@endunless
          </div>
        @empty
          <p class="small muted mb-0">Aucun travail validé pour le moment : vos projets validés par l’équipe apparaîtront ici.</p>
        @endforelse
      </x-panel>

      <x-panel title="Mes réalisations personnelles" :sub="$perso->count().' publication(s)'">
        @forelse ($perso as $a)
          @php($sub = $a->submissions->first())
          <div class="d-flex align-items-center gap-3 py-2 border-bottom">
            <span class="pf-dl-ico c-{{ $a->project->formation->code ?? 'DG' }}"><i class="fa-solid {{ $a->cover ? 'fa-image' : 'fa-file-lines' }}"></i></span>
            <div class="min-w-0 flex-grow-1">
              <b class="d-block text-truncate">{{ $a->project->title }}</b>
              <small class="muted">Publié le {{ $a->created_at?->translatedFormat('j M Y') }} · {{ $sub?->files->count() ?? 0 }} fichier(s)@if ($sub?->links) · {{ count($sub->links) }} lien(s)@endif</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-shrink-0">
              @unless ($apercu ?? false)<div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" role="switch" id="sw{{ $a->id }}" @checked($a->showcased) wire:click="basculer({{ $a->id }})" aria-label="Afficher {{ $a->project->title }} dans le portfolio">
                <label class="form-check-label small" for="sw{{ $a->id }}">{{ $a->showcased ? 'Publié' : 'Masqué' }}</label>
              </div>@endunless
              @unless ($apercu ?? false)<button class="btn btn-ghost btn-sm text-danger" wire:click="supprimer({{ $a->id }})" wire:confirm="Retirer définitivement « {{ $a->project->title }} » de votre portfolio ?" title="Supprimer" aria-label="Supprimer {{ $a->project->title }}"><i class="fa-solid fa-trash"></i></button>@endunless
            </div>
          </div>
        @empty
          <p class="small muted mb-0">Publiez vos propres créations avec le formulaire ci-contre : elles rejoindront votre portfolio sans attendre de validation.</p>
        @endforelse
      </x-panel>
    </div>

    <div class="stack">
      <x-panel title="Publier une réalisation" sub="Image, PDF, vidéo, archive ou lien · 50 Mo par fichier">
        @if ($apercu ?? false)<p class="small muted mb-0">Consultation administrateur — la publication est réservée à l'étudiant.</p>@endif
        @unless ($apercu ?? false)<form wire:submit="publier" class="d-flex flex-column gap-3">
          <div><label class="form-label" for="pubTitre">Titre</label>
            <input class="form-control @error('titre') is-invalid @enderror" id="pubTitre" wire:model="titre" maxlength="180" placeholder="Ex. Affiche pour le festival…">
            @error('titre')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
          <div><label class="form-label" for="pubDesc">Description <span class="small muted">(facultatif)</span></label>
            <textarea class="form-control" id="pubDesc" rows="3" wire:model="description" placeholder="Contexte, logiciels utilisés, client…"></textarea></div>
          <div><label class="form-label" for="pubFiles">Fichiers</label>
            <input type="file" id="pubFiles" class="form-control @error('fichiers.*') is-invalid @enderror" wire:model="fichiers" multiple>
            <div wire:loading wire:target="fichiers" class="small muted mt-1"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi des fichiers…</div>
            @error('fichiers.*')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            @error('fichiers')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
            @if ($fichiers)
              <ul class="small mt-2 mb-0 ps-3">@foreach ($fichiers as $i => $f)<li>{{ $f->getClientOriginalName() }} · {{ $size($f->getSize()) }} <button type="button" class="btn btn-link btn-sm p-0 text-danger" wire:click="retirerFichier({{ $i }})">retirer</button></li>@endforeach</ul>
            @endif
          </div>
          <div><label class="form-label" for="pubLiens">Liens <span class="small muted">(un par ligne, facultatif)</span></label>
            <textarea class="form-control" id="pubLiens" rows="2" wire:model="liens" placeholder="https://"></textarea></div>
          <div><button class="btn btn-primary btn-lg" type="submit" wire:loading.attr="disabled" wire:target="publier,fichiers"><i class="fa-solid fa-cloud-arrow-up"></i>Publier dans mon portfolio</button></div>
        </form>@endunless
      </x-panel>
    </div>
  </div>
</div>
