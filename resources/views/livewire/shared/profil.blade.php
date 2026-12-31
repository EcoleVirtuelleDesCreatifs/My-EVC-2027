<div>
@if ($u->student)<x-mon-eligibilite :s="$u->student" class="mb-4" />@endif
<div class="profile-layout">
  <x-panel title="Mes informations">
    <form wire:submit="enregistrer" class="d-flex flex-column gap-4">
      <div class="profile-identity">
        <span class="avatar lg profile-avatar">
          @if ($photo)<img src="{{ $photo->temporaryUrl() }}" alt="Aperçu de votre nouvelle photo" width="96" height="96">
          @elseif ($u->avatarUrl())<img src="{{ $u->avatarUrl() }}" alt="Photo de {{ $u->name }}" width="96" height="96">
          @else{{ $u->initials() }}@endif
        </span>
        <div class="profile-details">
          <h2 class="profile-name">{{ $u->name }}</h2>
          <p class="small muted mb-2 profile-email">{{ $u->email }}</p>
          <span class="pill p-info">{{ $u->roleLabel() }}</span>
          <div class="mt-3">
            <input type="file" id="profile-photo" class="visually-hidden" wire:model="photo" accept="image/*" aria-describedby="profile-photo-help">
            <label for="profile-photo" class="btn btn-ghost btn-sm mb-0"><i class="fa-solid fa-camera" aria-hidden="true"></i>Changer la photo</label>
            <p id="profile-photo-help" class="small muted mt-2 mb-0">Image · 4 Mo maximum · cadrage automatique</p>
            <span class="small muted" wire:loading wire:target="photo" role="status">Chargement de la photo…</span>
            @error('photo')<div class="small text-danger" role="alert">{{ $message }}</div>@enderror
          </div>
        </div>
      </div>
      @if ($u->student)
        <div class="profile-section">
          <h3 class="profile-section-title">Mon parcours à l’EVC</h3>
          <dl class="profile-facts">
            <div><dt>Matricule</dt><dd class="mono">{{ $u->student->matricule }}</dd></div>
            <div><dt>Formation(s)</dt><dd>{{ $u->student->formations->pluck('short_name')->implode(', ') }}</dd></div>
            <div><dt>Session</dt><dd>{{ $u->student->promotion?->name ?? '—' }}</dd></div>
          </dl>
          <p class="small muted mt-2 mb-0">Pour modifier vos informations d’inscription, contactez l’administration.</p>
        </div>
      @endif
      <div class="profile-section">
        <h3 class="profile-section-title">Mon identité</h3>
        <label class="form-label" for="name">Nom complet</label>
        <input class="form-control @error('name') is-invalid @enderror" type="text" id="name" wire:model="name" autocomplete="name" required>
        @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <label class="form-label mt-3" for="email">Adresse e-mail</label>
        <input class="form-control @error('email') is-invalid @enderror" type="email" id="email" wire:model="email" autocomplete="email" required>
        @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <p class="small muted mt-2 mb-0">L’e-mail sert d’identifiant de connexion et d’adresse de contact.</p>
      </div>
      <div class="profile-section">
        <h3 class="profile-section-title">Mes coordonnées</h3>
        <label class="form-label" for="phone">Téléphone / WhatsApp</label>
        <input class="form-control @error('phone') is-invalid @enderror" type="tel" id="phone" wire:model="phone" autocomplete="tel" placeholder="Ex. : +225 07 00 00 00 00">
        @error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      @if ($u->student)
        <div class="profile-section">
          <h3 class="profile-section-title">Mon dossier</h3>
          <div class="row g-3">
            <div class="col-sm-6"><label class="form-label" for="p-nais">Date de naissance</label><input class="form-control @error('birthDate') is-invalid @enderror" type="date" id="p-nais" wire:model="birthDate" max="{{ now()->toDateString() }}">@error('birthDate')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-gen">Genre</label><select class="form-select @error('gender') is-invalid @enderror" id="p-gen" wire:model="gender"><option value="">—</option><option>Femme</option><option>Homme</option></select>@error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-nat">Nationalité</label><input class="form-control @error('nationality') is-invalid @enderror" id="p-nat" wire:model="nationality" placeholder="Ivoirienne">@error('nationality')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-pays">Pays de résidence</label><input class="form-control @error('country') is-invalid @enderror" id="p-pays" wire:model="country" autocomplete="country-name">@error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-ville">Ville</label><input class="form-control @error('city') is-invalid @enderror" id="p-ville" wire:model="city">@error('city')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-com">Commune / quartier</label><input class="form-control @error('district') is-invalid @enderror" id="p-com" wire:model="district" placeholder="Cocody, Yopougon…">@error('district')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-sit">Situation actuelle</label><select class="form-select @error('occupation') is-invalid @enderror" id="p-sit" wire:model="occupation"><option value="">—</option>@foreach (['Élève', 'Étudiant(e)', 'Salarié(e)', 'En recherche'] as $sit)<option>{{ $sit }}</option>@endforeach</select>@error('occupation')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-etu">Niveau d'études</label><select class="form-select @error('educationLevel') is-invalid @enderror" id="p-etu" wire:model="educationLevel"><option value="">—</option>@foreach (['Sans diplôme', 'BEPC', 'BAC', 'BTS / BAC+2', 'Licence / BAC+3', 'Master / BAC+5', 'Autre'] as $etu)<option>{{ $etu }}</option>@endforeach</select>@error('educationLevel')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label" for="p-niv">Niveau en formation</label><select class="form-select @error('level') is-invalid @enderror" id="p-niv" wire:model="level">@foreach (['Débutant', 'Intermédiaire', 'Avancé'] as $niv)<option>{{ $niv }}</option>@endforeach</select>@error('level')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          </div>
          <p class="small muted mt-2 mb-0">Ces informations complètent votre dossier administratif — ce sont les mêmes que celles demandées à la préinscription.</p>
        </div>
      @endif
      <div class="profile-actions"><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="enregistrer,photo"><i class="fa-solid fa-check" aria-hidden="true"></i>Enregistrer les modifications</button><span class="small muted" wire:loading wire:target="enregistrer" role="status">Enregistrement…</span></div>
    </form>
  </x-panel>
  <x-panel title="Sécurité du compte">
    <p class="small muted mb-4">Choisissez un mot de passe unique d’au moins 8 caractères, contenant des lettres et des chiffres.</p>
    <form wire:submit="changerMotDePasse" class="d-flex flex-column gap-3">
      <div x-data="{ visible: false }">
        <div class="d-flex justify-content-between align-items-baseline gap-2"><label class="form-label" for="actuel">Mot de passe actuel</label><button class="btn btn-link link-u small p-0" type="button" x-on:click="visible = !visible" x-bind:aria-pressed="visible" aria-controls="actuel" x-text="visible ? 'Masquer' : 'Afficher'" aria-label="Afficher ou masquer le mot de passe actuel">Afficher</button></div>
        <input class="form-control @error('actuel') is-invalid @enderror" type="password" x-bind:type="visible ? 'text' : 'password'" id="actuel" wire:model="actuel" autocomplete="current-password">
        @error('actuel')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div x-data="{ visible: false }">
        <div class="d-flex justify-content-between align-items-baseline gap-2"><label class="form-label" for="nouveau">Nouveau mot de passe</label><button class="btn btn-link link-u small p-0" type="button" x-on:click="visible = !visible" x-bind:aria-pressed="visible" aria-controls="nouveau" x-text="visible ? 'Masquer' : 'Afficher'" aria-label="Afficher ou masquer le nouveau mot de passe">Afficher</button></div>
        <input class="form-control @error('nouveau') is-invalid @enderror" type="password" x-bind:type="visible ? 'text' : 'password'" id="nouveau" wire:model="nouveau" autocomplete="new-password">
        @error('nouveau')<div class="invalid-feedback">{{ $message }}</div>@enderror
      </div>
      <div x-data="{ visible: false }">
        <div class="d-flex justify-content-between align-items-baseline gap-2"><label class="form-label" for="conf">Confirmer le mot de passe</label><button class="btn btn-link link-u small p-0" type="button" x-on:click="visible = !visible" x-bind:aria-pressed="visible" aria-controls="conf" x-text="visible ? 'Masquer' : 'Afficher'" aria-label="Afficher ou masquer la confirmation du mot de passe">Afficher</button></div>
        <input class="form-control" type="password" x-bind:type="visible ? 'text' : 'password'" id="conf" wire:model="nouveau_confirmation" autocomplete="new-password">
      </div>
      <div class="profile-actions mt-2"><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="changerMotDePasse"><i class="fa-solid fa-lock" aria-hidden="true"></i>Modifier le mot de passe</button></div>
    </form>
  </x-panel>
</div>
</div>
