@php
  $toneStatut = ['brouillon' => 'mute', 'publiee' => 'ok', 'cloturee' => 'warn'];
  $toneCandidature = ['envoyee' => 'info', 'vue' => 'info', 'retenue' => 'ok', 'refusee' => 'mute'];
@endphp
<div>
  @if ($edition === null)
    <ul class="nav nav-tabs mb-3">
      <li class="nav-item"><button class="nav-link {{ $vue === 'radar' ? 'active' : '' }}" wire:click="$set('vue','radar')"><i class="fa-solid fa-satellite-dish me-1"></i>Radar Job EVC @if ($aTrier)<span class="tab-n tn-warn">{{ $aTrier }}</span>@endif</button></li>
      <li class="nav-item"><button class="nav-link {{ $vue === 'offres' ? 'active' : '' }}" wire:click="$set('vue','offres')">Offres de l’école <span class="tab-n">{{ $offres->count() }}</span></button></li>
      <li class="nav-item"><button class="nav-link {{ $vue === 'reglages' ? 'active' : '' }}" wire:click="$set('vue','reglages')"><i class="fa-solid fa-sliders me-1"></i>Réglages du radar</button></li>
    </ul>
  @endif
  @if ($edition === null && $vue === 'radar')
    <livewire:admin.radar-job />
  @elseif ($edition === null && $vue === 'reglages')
    <livewire:admin.radar-reglages />
  @elseif ($edition === null)
    <div class="filters-row mb-3">
      <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Titre ou entreprise…" wire:model.live.debounce.300ms="q" aria-label="Rechercher une offre"></label>
      <select class="form-select" wire:model.live="statut" aria-label="Statut"><option value="">Tous les statuts</option>@foreach ($statuts as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
    </div>

    @forelse ($offres as $o)
      <x-panel :p0="true" class="mb-3">
        <div class="row-item" style="align-items:flex-start">
          <span class="pf-dl-ico"><i class="fa-solid fa-briefcase"></i></span>
          <div class="ri-main">
            <div class="ri-t">{{ $o->title }}</div>
            <div class="ri-s d-flex flex-wrap align-items-center gap-2">
              <span>@if ($o->company){{ $o->company }} · @endif{{ $o->contract_type }}@if ($o->location) · {{ $o->location }}@endif@if ($o->salary) · {{ $o->salary }}@endif</span>
              <span class="muted">— {{ $o->targetLabel() }}</span>
              @if ($o->expires_on)<span class="muted">· expire le {{ $o->expires_on->translatedFormat('j M Y') }}</span>@endif
              @if ($o->published_at)<span class="muted">· publiée le {{ $o->published_at->translatedFormat('j M Y') }}</span>@endif
            </div>
            @if ($o->description)<p class="small muted mb-0 mt-1">{{ \Illuminate\Support\Str::limit(strip_tags($o->description), 220) }}</p>@endif
          </div>
          <x-pill :tone="$toneStatut[$o->status] ?? 'mute'">{{ $statuts[$o->status] }}</x-pill>
          <button class="btn btn-quiet btn-sm" wire:click="voirCandidatures({{ $o->id }})" @if ($candidatures[$o->id] ?? false) aria-expanded="true" @endif><i class="fa-solid fa-users"></i>{{ $o->applications_count }}</button>
          <button class="btn btn-ghost btn-sm" wire:click="editer({{ $o->id }})"><i class="fa-solid fa-pen"></i>Modifier</button>
          @if ($o->status === 'brouillon')
            <button class="btn btn-primary btn-sm" wire:click="publier({{ $o->id }})"><i class="fa-solid fa-paper-plane"></i>Publier</button>
          @elseif ($o->status === 'publiee')
            <button class="btn btn-ghost btn-sm" wire:click="cloturer({{ $o->id }})" wire:confirm="Clôturer cette offre ? Les étudiants ne pourront plus postuler."><i class="fa-solid fa-flag-checkered"></i>Clôturer</button>
          @else
            <button class="btn btn-ghost btn-sm" wire:click="rouvrir({{ $o->id }})"><i class="fa-solid fa-rotate-left"></i>Rouvrir</button>
          @endif
          <button class="btn btn-quiet btn-sm text-danger" wire:click="supprimer({{ $o->id }})" wire:confirm="Supprimer définitivement cette offre et ses candidatures ?"><i class="fa-solid fa-trash"></i></button>
        </div>

        @if ($candidatures[$o->id] ?? false)
          <div class="p-3" style="border-top:1px solid var(--line,#e5e7eb)">
            @forelse ($o->applications->sortByDesc('created_at') as $app)
              <div class="d-flex align-items-start gap-3 py-2 @unless ($loop->last) border-bottom @endunless">
                <x-photo-etudiant :s="$app->student" />
                <div class="min-w-0 flex-grow-1">
                  <b class="d-block">{{ $app->student->user->name }} <span class="mono small muted">{{ $app->student->matricule }}</span></b><x-tag-eligibilite :s="$app->student" />
                  <small class="muted">candidature du {{ $app->created_at->translatedFormat('j M Y à H:i') }}</small>
                  <p class="small mb-1 mt-1" style="white-space:pre-line">{{ $app->message }}</p>
                  <div class="d-flex flex-wrap gap-2">
                    @if ($app->join_dossier_cv && $app->student->cv_path)
                      <a class="btn btn-quiet btn-sm py-0 px-2 small" href="{{ route('fichier.dossier', [$app->student, 'cv']) }}"><i class="fa-solid fa-file-arrow-down me-1"></i>CV du dossier</a>
                    @endif
                    @if ($app->cv_path)
                      <a class="btn btn-quiet btn-sm py-0 px-2 small" href="{{ route('fichier.candidature.offre', $app) }}"><i class="fa-solid fa-file-arrow-down me-1"></i>{{ str($app->cv_name)->limit(30) }}</a>
                    @endif
                    <a class="btn btn-quiet btn-sm py-0 px-2 small" href="{{ route('admin.etudiant', $app->student) }}" wire:navigate><i class="fa-solid fa-user me-1"></i>Fiche</a>
                  </div>
                </div>
                <div class="d-flex flex-column align-items-end gap-1 flex-shrink-0">
                  <x-pill :tone="$toneCandidature[$app->status] ?? 'mute'">{{ $statutsCandidature[$app->status] }}</x-pill>
                  <div class="btn-group btn-group-sm">
                    @foreach (['vue' => 'fa-eye', 'retenue' => 'fa-circle-check', 'refusee' => 'fa-circle-xmark'] as $k => $ic)
                      @if ($app->status !== $k)<button class="btn btn-quiet" wire:click="statutCandidature({{ $app->id }}, '{{ $k }}')" title="{{ $statutsCandidature[$k] }}"><i class="fa-solid {{ $ic }}"></i></button>@endif
                    @endforeach
                  </div>
                </div>
              </div>
            @empty
              <p class="small muted mb-0">Aucune candidature pour cette offre.</p>
            @endforelse
          </div>
        @endif
      </x-panel>
    @empty
      <x-panel><div class="empty"><i class="fa-solid fa-briefcase"></i><p>Aucune offre pour le moment. Créez la première avec « Nouvelle offre ».</p></div></x-panel>
    @endforelse
  @else
    <x-panel :title="$edition ? 'Modifier l’offre' : ($leadId ? 'Transférer l’offre du radar' : 'Nouvelle offre')" :sub="$leadId ? 'Relisez, corrigez si besoin, puis choisissez les étudiants' : 'Rédigez l’offre puis choisissez à qui elle est destinée'">
      <div class="row g-3">
        <div class="col-md-8"><label class="form-label">Titre du poste *</label><input class="form-control" wire:model="title" placeholder="ex. Infographiste junior — studio partenaire">@error('title')<div class="field-error">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label">Entreprise / partenaire</label><input class="form-control" wire:model="company" placeholder="ex. Studio Nova"></div>
        <div class="col-md-4"><label class="form-label">Type de contrat *</label><select class="form-select" wire:model="contract_type">@foreach ($contrats as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label">Lieu</label><input class="form-control" wire:model="location" placeholder="ex. Abidjan, télétravail…"></div>
        <div class="col-md-4"><label class="form-label">Rémunération</label><input class="form-control" wire:model="salary" placeholder="ex. 150 000 FCFA / mois"></div>
        <div class="col-12"><x-rich-editor field="description" label="Description de la mission" wire:key="offre-editor-{{ $edition ?? 'new' }}" />@error('description')<div class="field-error">{{ $message }}</div>@enderror</div>
        <div class="col-md-8"><label class="form-label">Lien externe (facultatif)</label><input class="form-control" wire:model="external_url" placeholder="https://…">@error('external_url')<div class="field-error">{{ $message }}</div>@enderror</div>
        <div class="col-md-4"><label class="form-label">Date limite (facultatif)</label><input type="date" class="form-control" wire:model="expires_on">@error('expires_on')<div class="field-error">{{ $message }}</div>@enderror</div>
      </div>

      <hr class="my-4">
      <h3 class="h6 mb-2"><i class="fa-solid fa-bullseye me-1"></i>Destinataires</h3>
      <div class="d-flex flex-wrap gap-3 mb-3">
        @foreach (['tous' => 'Tous les étudiants', 'formations' => 'Par formation', 'etudiants' => 'Étudiants précis'] as $k => $l)
          <label class="form-check"><input type="radio" class="form-check-input" wire:model.live="ciblage" value="{{ $k }}"><span class="form-check-label">{{ $l }}</span></label>
        @endforeach
      </div>

      @if ($ciblage === 'formations')
        <div class="d-flex flex-wrap gap-2">
          @foreach ($formations as $f)
            <label class="form-check border rounded-3 px-3 py-2"><input type="checkbox" class="form-check-input" wire:model="formationIds" value="{{ $f->id }}"><span class="form-check-label">{{ $f->short_name }} — {{ $f->name }}</span></label>
          @endforeach
        </div>
        @error('formationIds')<div class="field-error">{{ $message }}</div>@enderror
      @elseif ($ciblage === 'etudiants')
        <div class="d-flex flex-wrap gap-2 mb-2">
          @forelse ($cibles as $cid => $nom)
            <span class="badge text-bg-secondary d-inline-flex align-items-center gap-2">{{ $nom }}<button type="button" class="btn-close btn-close-white" style="font-size:.55rem" wire:click="retirerCible({{ $cid }})" aria-label="Retirer"></button></span>
          @empty
            <span class="small muted">Aucun étudiant choisi — recherchez par nom ou matricule.</span>
          @endforelse
        </div>
        @if ($recommandes->isNotEmpty())
          <div class="rj-reco">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2"><b>Étudiants recommandés pour cette offre</b><span class="small muted">selon leur formation, les plus avancés d’abord</span>
              <button type="button" class="btn btn-ghost btn-sm ms-auto" wire:click="ajouterRecommandes">Les choisir tous ({{ $recommandes->count() }})</button></div>
            <div class="d-flex flex-wrap gap-2">@foreach ($recommandes as $r)@unless (isset($cibles[$r->id]))<button type="button" class="rj-etu" wire:click="ajouterCible({{ $r->id }})" wire:key="reco-{{ $r->id }}"><x-avatar :src="$r->photoUrl()" :name="$r->user->name" :size="34" /><span>{{ $r->user->name }}<small>{{ $r->formations->pluck('code')->implode(' + ') }}, {{ $r->valides }} projet{{ $r->valides > 1 ? 's' : '' }} validé{{ $r->valides > 1 ? 's' : '' }}</small></span><i class="fa-solid fa-plus"></i></button>@endunless @endforeach</div>
          </div>
        @endif
        <label class="search-field" style="max-width:420px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom ou matricule de l’étudiant…" wire:model.live.debounce.300ms="rechercheEtudiant"></label>
        @foreach ($resultats as $r)
          <button type="button" class="btn btn-quiet btn-sm mt-1 me-1" wire:click="ajouterCible({{ $r->id }})"><i class="fa-solid fa-plus me-1"></i>{{ $r->user->name }} <span class="mono muted">{{ $r->matricule }}</span></button>
        @endforeach
        @error('cibles')<div class="field-error">{{ $message }}</div>@enderror
      @endif

      <div class="d-flex gap-2 mt-4">
        <button class="btn btn-primary" wire:click="enregistrer(true)" wire:confirm="Publier cette offre ? Les étudiants ciblés seront notifiés."><i class="fa-solid fa-paper-plane"></i>Enregistrer et publier</button>
        <button class="btn btn-ghost" wire:click="enregistrer(false)"><i class="fa-solid fa-floppy-disk"></i>Enregistrer en brouillon</button>
        <button class="btn btn-quiet" wire:click="fermer"><i class="fa-solid fa-xmark"></i>Annuler</button>
      </div>
    </x-panel>
  @endif
</div>
