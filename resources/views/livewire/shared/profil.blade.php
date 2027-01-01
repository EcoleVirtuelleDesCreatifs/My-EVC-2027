<div>
@php($s = $u->student)
@php($etapes = $s?->profilComplet() ?? [])
@php($manque = array_filter($etapes, fn ($e) => ! $e[1]))
@php($pct = $etapes ? (int) round((count($etapes) - count($manque)) / count($etapes) * 100) : 100)
@php($onglets = $s ? ['identite' => ['Identité', 'fa-user'], 'coordonnees' => ['Coordonnées', 'fa-location-dot'], 'reseaux' => ['Réseaux', 'fa-share-nodes'], 'urgence' => ['Urgence', 'fa-phone'], 'securite' => ['Mot de passe', 'fa-lock']] : ['identite' => ['Mes informations', 'fa-user'], 'securite' => ['Mot de passe', 'fa-lock']])
<div class="profile-layout" x-data="{ t: $wire.entangle('onglet') }">
  <aside class="panel profile-side">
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
      </div>
    </div>
    @if ($s)
      <div class="profile-pct">
        <div class="d-flex justify-content-between align-items-baseline"><b>{{ $pct === 100 ? 'Profil complet' : 'Profil rempli à '.$pct.' %' }}</b>@if ($manque)<span class="small muted">{{ count($manque) }} à compléter</span>@endif</div>
        <div class="elig-bar" role="img" aria-label="Profil rempli à {{ $pct }} %"><i style="width:{{ $pct }}%"></i></div>
        @if ($manque)<div class="profile-manque">@foreach ($manque as $nom => [$ou])<button type="button" x-on:click="t = '{{ $ou }}'; $nextTick(() => $refs.fiche.scrollIntoView({ block: 'start', behavior: 'smooth' }))"><i class="fa-solid fa-plus" aria-hidden="true"></i>{{ $nom }}</button>@endforeach</div>@endif
      </div>
      <div class="profile-parcours">
        <h3 class="profile-section-title">Mon parcours à l’EVC</h3>
        <dl class="profile-facts">
          <div><dt>Matricule</dt><dd class="mono">{{ $s->matricule }}</dd></div>
          <div><dt>Formation(s)</dt><dd>{{ $s->formations->pluck('short_name')->implode(', ') }}</dd></div>
          <div><dt>Session</dt><dd>{{ $s->promotion?->name ?? '—' }}</dd></div>
        </dl>
        <p class="small muted mt-2 mb-0">Une erreur ici ? Écrivez à l’administration.</p>
      </div>
    @endif
  </aside>

  <div class="panel profile-main" x-ref="fiche">
    <div class="profile-tabs" role="tablist" aria-label="Rubriques du profil">
      @foreach ($onglets as $cle => [$nom, $ic])
        <button type="button" role="tab" id="tab-{{ $cle }}" aria-controls="vue-{{ $cle }}" x-bind:aria-selected="t === '{{ $cle }}'" x-bind:class="t === '{{ $cle }}' && 'on'" x-on:click="t = '{{ $cle }}'"><i class="fa-solid {{ $ic }}" aria-hidden="true"></i>{{ $nom }}</button>
      @endforeach
    </div>
    <form wire:submit="enregistrer" class="profile-form" x-show="t !== 'securite'" novalidate>
      <section id="vue-identite" role="tabpanel" aria-labelledby="tab-identite" x-show="t === 'identite'">
        <div class="profile-photo">
          <input type="file" id="profile-photo" class="visually-hidden" wire:model="photo" accept="image/*" aria-describedby="profile-photo-help">
          <label for="profile-photo" class="btn btn-ghost btn-sm mb-0"><i class="fa-solid fa-camera" aria-hidden="true"></i>{{ $u->avatarUrl() ? 'Changer la photo' : 'Ajouter une photo' }}</label>
          <span id="profile-photo-help" class="small muted">{{ $photo ? 'Photo prête : enregistrez pour la garder.' : 'Image de 4 Mo maximum' }}</span>
          <span class="small muted" wire:loading wire:target="photo" role="status">Chargement de la photo…</span>
          @error('photo')<div class="small text-danger w-100" role="alert">{{ $message }}</div>@enderror
        </div>
        <div class="row g-3">
        <div class="col-12"><label class="form-label" for="name">Nom complet</label><input class="form-control @error('name') is-invalid @enderror" type="text" id="name" wire:model="name" autocomplete="name" required>@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label" for="email">Adresse e-mail</label><input class="form-control @error('email') is-invalid @enderror" type="email" id="email" wire:model="email" autocomplete="email" aria-describedby="email-aide" required>@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror<p id="email-aide" class="small muted mt-2 mb-0">Elle sert à vous connecter et à recevoir nos messages.</p></div>
        @if ($s)
        <div class="col-sm-6"><label class="form-label" for="p-nais">Date de naissance</label><input class="form-control @error('birthDate') is-invalid @enderror" type="date" id="p-nais" wire:model="birthDate" max="{{ now()->toDateString() }}">@error('birthDate')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-gen">Genre</label><select class="form-select @error('gender') is-invalid @enderror" id="p-gen" wire:model="gender"><option value="">À choisir</option>@foreach (['Femme', 'Homme'] as $o)<option>{{ $o }}</option>@endforeach</select>@error('gender')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-nat">Nationalité</label><input class="form-control @error('nationality') is-invalid @enderror" type="text" id="p-nat" wire:model="nationality" placeholder="Ivoirienne">@error('nationality')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        @endif
        </div>
        @unless ($s)<h3 class="profile-section-title mt-4">Mes coordonnées</h3><div class="row g-3"><div class="col-12"><label class="form-label" for="phone">Téléphone / WhatsApp</label><input class="form-control @error('phone') is-invalid @enderror" type="tel" id="phone" wire:model="phone" placeholder="+225 07 00 00 00 00" autocomplete="tel">@error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div></div>@endunless
      </section>
      @if ($s)
      <section id="vue-coordonnees" role="tabpanel" aria-labelledby="tab-coordonnees" x-show="t === 'coordonnees'" x-cloak>
        <div class="row g-3">
        <div class="col-12"><label class="form-label" for="phone">Téléphone / WhatsApp</label><input class="form-control @error('phone') is-invalid @enderror" type="tel" id="phone" wire:model="phone" placeholder="+225 07 00 00 00 00" autocomplete="tel">@error('phone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-pays">Pays de résidence</label><input class="form-control @error('country') is-invalid @enderror" type="text" id="p-pays" wire:model="country" autocomplete="country-name">@error('country')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-ville">Ville</label><input class="form-control @error('city') is-invalid @enderror" type="text" id="p-ville" wire:model="city">@error('city')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-com">Commune / quartier</label><input class="form-control @error('district') is-invalid @enderror" type="text" id="p-com" wire:model="district" placeholder="Cocody, Yopougon…">@error('district')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-sit">Situation actuelle</label><select class="form-select @error('occupation') is-invalid @enderror" id="p-sit" wire:model="occupation"><option value="">À choisir</option>@foreach (['Élève', 'Étudiant(e)', 'Salarié(e)', 'En recherche'] as $o)<option>{{ $o }}</option>@endforeach</select>@error('occupation')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-etu">Niveau d’études</label><select class="form-select @error('educationLevel') is-invalid @enderror" id="p-etu" wire:model="educationLevel"><option value="">À choisir</option>@foreach (['Sans diplôme', 'BEPC', 'BAC', 'BTS / BAC+2', 'Licence / BAC+3', 'Master / BAC+5', 'Autre'] as $o)<option>{{ $o }}</option>@endforeach</select>@error('educationLevel')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-niv">Niveau en formation</label><select class="form-select @error('level') is-invalid @enderror" id="p-niv" wire:model="level">@foreach (['Débutant', 'Intermédiaire', 'Avancé'] as $o)<option>{{ $o }}</option>@endforeach</select>@error('level')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="p-dispo">Quand êtes-vous disponible ?</label><select class="form-select @error('disponibilite') is-invalid @enderror" id="p-dispo" wire:model="disponibilite"><option value="">À choisir</option>@foreach (\App\Models\Student::DISPONIBILITES as $o)<option>{{ $o }}</option>@endforeach</select>@error('disponibilite')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
      </section>
      <section id="vue-reseaux" role="tabpanel" aria-labelledby="tab-reseaux" x-show="t === 'reseaux'" x-cloak>
        <p class="small muted">Collez le lien de vos profils, ou tapez votre pseudo. Remplissez seulement ceux que vous utilisez. L’équipe EVC est la seule à les voir.</p>
        <div class="row g-3">
          @foreach (\App\Support\Liens::RESEAUX as $cle => [$nom, $ic, , , $ex])
            <div class="col-sm-6"><label class="form-label" for="r-{{ $cle }}"><i class="{{ $ic }} profile-ic" aria-hidden="true"></i>{{ $nom }}</label><input class="form-control @error('reseaux.'.$cle) is-invalid @enderror" type="text" inputmode="url" autocapitalize="none" spellcheck="false" id="r-{{ $cle }}" wire:model="reseaux.{{ $cle }}" placeholder="{{ $ex }}">@error('reseaux.'.$cle)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          @endforeach
        <div class="col-12"><label class="form-label" for="p-log">Logiciels que vous maîtrisez</label><input class="form-control @error('logiciels') is-invalid @enderror" type="text" id="p-log" wire:model="logiciels" placeholder="Photoshop, Canva, Word…">@error('logiciels')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
      </section>
      <section id="vue-urgence" role="tabpanel" aria-labelledby="tab-urgence" x-show="t === 'urgence'" x-cloak>
        <p class="small muted">La personne que l’école appelle s’il vous arrive quelque chose. L’équipe EVC est la seule à voir ce contact.</p>
        <div class="row g-3">
        <div class="col-sm-6"><label class="form-label" for="ur-nom">Nom et prénoms</label><input class="form-control @error('urgence.nom') is-invalid @enderror" type="text" id="ur-nom" wire:model="urgence.nom">@error('urgence.nom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="ur-lien">Lien avec vous</label><input class="form-control @error('urgence.lien') is-invalid @enderror" type="text" id="ur-lien" wire:model="urgence.lien" placeholder="Mère, frère, conjoint…">@error('urgence.lien')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="ur-tel">Téléphone / WhatsApp</label><input class="form-control @error('urgence.tel') is-invalid @enderror" type="tel" id="ur-tel" wire:model="urgence.tel" placeholder="+225 07 00 00 00 00">@error('urgence.tel')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="ur-ville">Ville</label><input class="form-control @error('urgence.ville') is-invalid @enderror" type="text" id="ur-ville" wire:model="urgence.ville">@error('urgence.ville')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
      </section>
      @endif
      <div class="profile-actions"><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="enregistrer,photo"><i class="fa-solid fa-check" aria-hidden="true"></i>Enregistrer</button><span class="small muted" wire:loading wire:target="enregistrer" role="status">Enregistrement…</span></div>
    </form>
    <section id="vue-securite" class="profile-form" role="tabpanel" aria-labelledby="tab-securite" x-show="t === 'securite'" x-cloak>
      <h3 class="profile-section-title">Sécurité du compte</h3>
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
    </section>
  </div>
</div>
@if ($s)<x-mon-eligibilite :s="$s" class="mt-4" />@endif
</div>
