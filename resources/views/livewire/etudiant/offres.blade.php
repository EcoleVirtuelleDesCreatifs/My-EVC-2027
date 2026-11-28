@php($toneCandidature = ['envoyee' => 'info', 'vue' => 'info', 'retenue' => 'ok', 'refusee' => 'mute'])
<div class="stack">
  <section class="rp-hero">
    <span class="rp-hero-i"><i class="fa-solid fa-briefcase"></i></span>
    <div>
      <h2>Offres d’emploi</h2>
      <p class="mb-0">Stages, missions et postes sélectionnés par l’équipe pour votre profil. Postulez directement : votre dossier pro (CV, lettre, portfolio) accompagne votre candidature.</p>
    </div>
  </section>

  <div class="u-grid u-2-1 align-items-start">
    <div class="stack">
      <x-panel :title="$offres->count().' offre'.($offres->count() > 1 ? 's' : '').' pour vous'" sub="Publiées par l’équipe selon votre formation et votre profil">
        @forelse ($offres as $o)
          <div class="py-3 @unless ($loop->last) border-bottom @endunless">
            <div class="d-flex align-items-start gap-3">
              <span class="pf-dl-ico"><i class="fa-solid fa-briefcase"></i></span>
              <div class="min-w-0 flex-grow-1">
                <b class="d-block">{{ $o->title }}</b>
                <small class="muted">@if ($o->company){{ $o->company }} · @endif{{ $o->contract_type }}@if ($o->location) · {{ $o->location }}@endif@if ($o->salary) · {{ $o->salary }}@endif</small>
                @if ($o->expires_on)<small class="d-block muted">Candidatez avant le {{ $o->expires_on->translatedFormat('j M Y') }}</small>@endif
              </div>
              @if ($postulees->contains($o->id))
                <x-pill tone="ok"><i class="fa-solid fa-circle-check me-1"></i>Candidature envoyée</x-pill>
              @else
                <button class="btn btn-primary btn-sm flex-shrink-0" wire:click="ouvrirPostuler({{ $o->id }})"><i class="fa-solid fa-paper-plane"></i>Postuler</button>
              @endif
            </div>
            @if ($o->description)
              <details class="mt-2" style="font-size:.9rem">
                <summary class="link-evc" style="cursor:pointer">Voir le détail de l’offre</summary>
                <div class="small muted mb-1 mt-2 rich-text">{!! $o->description !!}</div>
                @if ($o->external_url)<a class="btn btn-ghost btn-sm mt-1" href="{{ $o->external_url }}" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i>Voir l’annonce complète</a>@endif
              </details>
            @endif
            @if ($postulerId === $o->id)
              <form class="mt-3 p-3 rounded-3" style="background:var(--soft,#f8f9fc)" wire:submit="postuler({{ $o->id }})">
                <label class="form-label small mb-1">Votre message de motivation *</label>
                <textarea class="form-control" rows="4" wire:model="message" maxlength="2000" placeholder="Présentez-vous et expliquez en quelques lignes pourquoi cette offre vous intéresse…"></textarea>
                @error('message')<div class="field-error">{{ $message }}</div>@enderror
                <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                  @if ($student?->cv_path)
                    <label class="form-check small"><input type="checkbox" class="form-check-input" wire:model="joindreCv"><span class="form-check-label">Joindre le CV de mon dossier pro</span></label>
                  @endif
                  <label class="btn btn-ghost btn-sm mb-0"><i class="fa-solid fa-paperclip me-1"></i>Joindre un autre CV<input type="file" wire:model="cvUpload" class="d-none" accept=".pdf,.doc,.docx,.odt"></label>
                  @if ($cvUpload)<span class="small muted"><i class="fa-solid fa-file me-1"></i>{{ $cvUpload->getClientOriginalName() }}</span>@endif
                  <div wire:loading wire:target="cvUpload" class="small muted"><i class="fa-solid fa-circle-notch fa-spin me-1"></i>Envoi du fichier…</div>
                </div>
                @error('cvUpload')<div class="field-error">{{ $message }}</div>@enderror
                <div class="d-flex gap-2 mt-3">
                  <button class="btn btn-primary btn-sm" type="submit"><i class="fa-solid fa-paper-plane"></i>Envoyer ma candidature</button>
                  <button class="btn btn-quiet btn-sm" type="button" wire:click="fermerPostuler"><i class="fa-solid fa-xmark"></i>Annuler</button>
                </div>
              </form>
            @endif
          </div>
        @empty
          <p class="small muted mb-0">Aucune offre ne correspond à votre profil pour le moment — les nouvelles opportunités arrivent ici et vous êtes notifié(e).</p>
        @endforelse
      </x-panel>
    </div>

    <div class="stack">
      <x-panel :title="'Mes candidatures'" :sub="$candidatures->count().' candidature'.($candidatures->count() > 1 ? 's' : '')">
        @forelse ($candidatures as $app)
          <div class="d-flex align-items-start gap-2 py-2 @unless ($loop->last) border-bottom @endunless">
            <div class="min-w-0 flex-grow-1">
              <b class="d-block text-truncate">{{ $app->offer->title }}</b>
              <small class="muted">envoyée le {{ $app->created_at->translatedFormat('j M Y') }}</small>
            </div>
            <x-pill :tone="$toneCandidature[$app->status] ?? 'mute'">{{ $statuts[$app->status] }}</x-pill>
            @if ($app->status === 'envoyee')
              <button class="btn btn-quiet btn-sm text-danger" wire:click="retirer({{ $app->id }})" wire:confirm="Retirer cette candidature ?"><i class="fa-solid fa-xmark"></i></button>
            @endif
          </div>
        @empty
          <p class="small muted mb-0">Vous n’avez pas encore postulé. Vos candidatures et leur suivi apparaîtront ici.</p>
        @endforelse
      </x-panel>

      <x-panel title="Bon à savoir">
        <ul class="small muted mb-0 ps-3">
          <li>Complétez votre <a href="{{ route('etudiant.dossier') }}" wire:navigate>dossier pro</a> : CV, lettre et biographie renforcent vos candidatures.</li>
          <li class="mt-1">Votre <a href="{{ route('etudiant.portfolio') }}" wire:navigate>portfolio</a> peut être joint à vos échanges avec l’employeur.</li>
          <li class="mt-1">L’équipe suit chaque candidature et vous notifie de son évolution.</li>
        </ul>
      </x-panel>
    </div>
  </div>
</div>
