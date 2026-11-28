@php($size = fn (?string $p) => $p && \Illuminate\Support\Facades\Storage::disk('local')->exists($p) ? (\Illuminate\Support\Facades\Storage::disk('local')->size($p) >= 1048576 ? number_format(\Illuminate\Support\Facades\Storage::disk('local')->size($p) / 1048576, 1, ',', ' ').' Mo' : max(1, round(\Illuminate\Support\Facades\Storage::disk('local')->size($p) / 1024)).' Ko') : null)
<div class="stack">
  <section class="rp-hero">
    <span class="rp-hero-i"><i class="fa-solid fa-id-card-clip"></i></span>
    <div>
      <h2>Mon dossier pro</h2>
      <p class="mb-0">Déposez votre CV, votre lettre de motivation et rédigez votre biographie. Ces pièces accompagnent votre profil : l'équipe EVC et ses partenaires peuvent les consulter pour des opportunités de stage ou d'embauche.</p>
    </div>
  </section>

  @if ($apercu ?? false)<div class="alert-strip as-info"><i class="fa-solid fa-eye"></i><span>Aperçu administrateur — vous consultez le dossier pro de <b>{{ $s->name }}</b> en lecture seule.</span></div>@endif

  <div class="u-grid u-2-1 align-items-start">
    <div class="stack">
      <x-panel title="Mon CV" sub="PDF, Word ou OpenDocument · 10 Mo max.">
        @if ($s->cv_path)
          <div class="rp-file">
            <span class="pf-dl-ico c-DG"><i class="fa-solid fa-file-user"></i></span>
            <a class="pf-dl-name" href="{{ route('fichier.dossier', [$s, 'cv']) }}"><b>{{ $s->cv_name }}</b><small>@if ($size($s->cv_path)){{ $size($s->cv_path) }} · @endif déposé le {{ $s->updated_at->translatedFormat('j F Y') }}</small></a>
            @unless ($apercu ?? false)<button class="btn btn-ghost btn-sm text-danger flex-shrink-0" wire:click="retirer('cv')" wire:confirm="Retirer votre CV du dossier ?" title="Retirer" aria-label="Retirer le CV"><i class="fa-solid fa-trash"></i></button>@endunless
          </div>
        @else
          <p class="small muted">Aucun CV déposé pour le moment.</p>
        @endif
        @unless ($apercu ?? false)<form wire:submit="deposerCv" class="d-flex gap-2 mt-3 align-items-start">
          <div class="flex-grow-1">
            <input type="file" class="form-control @error('cv') is-invalid @enderror" wire:model="cv" accept=".pdf,.doc,.docx,.odt" aria-label="Choisir un fichier CV">
            <div wire:loading wire:target="cv" class="small muted mt-1"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi du fichier…</div>
            @error('cv')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
          </div>
          <button class="btn btn-primary flex-shrink-0" type="submit" wire:loading.attr="disabled" wire:target="deposerCv,cv"><i class="fa-solid fa-cloud-arrow-up"></i>{{ $s->cv_path ? 'Remplacer' : 'Déposer' }}</button>
        </form>@endunless
      </x-panel>

      <x-panel title="Ma lettre de motivation" sub="PDF, Word ou OpenDocument · 10 Mo max.">
        @if ($s->lm_path)
          <div class="rp-file">
            <span class="pf-dl-ico c-CM"><i class="fa-solid fa-envelope-open-text"></i></span>
            <a class="pf-dl-name" href="{{ route('fichier.dossier', [$s, 'lm']) }}"><b>{{ $s->lm_name }}</b><small>@if ($size($s->lm_path)){{ $size($s->lm_path) }} · @endif déposée le {{ $s->updated_at->translatedFormat('j F Y') }}</small></a>
            @unless ($apercu ?? false)<button class="btn btn-ghost btn-sm text-danger flex-shrink-0" wire:click="retirer('lm')" wire:confirm="Retirer votre lettre de motivation du dossier ?" title="Retirer" aria-label="Retirer la lettre de motivation"><i class="fa-solid fa-trash"></i></button>@endunless
          </div>
        @else
          <p class="small muted">Aucune lettre de motivation déposée.</p>
        @endif
        @unless ($apercu ?? false)<form wire:submit="deposerLm" class="d-flex gap-2 mt-3 align-items-start">
          <div class="flex-grow-1">
            <input type="file" class="form-control @error('lm') is-invalid @enderror" wire:model="lm" accept=".pdf,.doc,.docx,.odt" aria-label="Choisir une lettre de motivation">
            <div wire:loading wire:target="lm" class="small muted mt-1"><i class="fa-solid fa-spinner fa-spin me-1"></i>Envoi du fichier…</div>
            @error('lm')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
          </div>
          <button class="btn btn-primary flex-shrink-0" type="submit" wire:loading.attr="disabled" wire:target="deposerLm,lm"><i class="fa-solid fa-cloud-arrow-up"></i>{{ $s->lm_path ? 'Remplacer' : 'Déposer' }}</button>
        </form>@endunless
      </x-panel>
    </div>

    <div class="stack">
      <x-panel title="Ma biographie" sub="Présentez-vous en quelques lignes : parcours, spécialités, ambitions">
        @if ($apercu ?? false)<p class="mb-0" style="white-space:pre-line">{{ $s->biography ?: "Aucune biographie renseignée." }}</p>@else<form wire:submit="enregistrerBio" class="d-flex flex-column gap-3">
          <div><textarea class="form-control @error('bio') is-invalid @enderror" rows="10" wire:model="bio" maxlength="3000" placeholder="Ex. Étudiant en design graphique à l'EVC, passionné par l'identité visuelle et les réseaux sociaux…"></textarea>
            @error('bio')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            <div class="small muted mt-1 text-end"><span x-text="$wire.bio.length">0</span> / 3000</div></div>
          <div><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="enregistrerBio"><i class="fa-solid fa-floppy-disk"></i>Enregistrer ma biographie</button></div>
        </form>@endif
      </x-panel>
      <x-panel title="Bon à savoir">
        <ul class="small mb-0 ps-3 d-flex flex-column gap-1">
          <li>Un CV à jour augmente vos chances d'être recommandé auprès des entreprises partenaires.</li>
          <li>La lettre de motivation peut être générale ou ciblée pour une opportunité précise.</li>
          <li>Remplacer un fichier supprime l'ancienne version définitivement.</li>
        </ul>
      </x-panel>
    </div>
  </div>
</div>
