@php($champ = fn ($k) => 'form-control'.($errors->has($k) ? ' is-invalid' : ''))
<div class="u-grid u-2-1 align-items-start">
  <form class="stack" wire:submit="enregistrer">
    <x-panel title="Identité">
      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        @if ($logo && in_array(strtolower($logo->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))<img src="{{ $logo->temporaryUrl() }}" alt="Nouveau logo" class="reco-logo xl">@elseif ($co->logoUrl())<img src="{{ $co->logoUrl() }}" alt="Logo" class="reco-logo xl">@else<span class="reco-logo xl"><i class="fa-solid fa-image"></i></span>@endif
        <div><input type="file" id="fi-l" class="visually-hidden" wire:model="logo" accept="image/png,image/jpeg,image/webp"><label for="fi-l" class="btn btn-ghost btn-sm mb-0">{{ $co->logo_path ? 'Changer le logo' : 'Ajouter le logo' }}</label><div class="small muted mt-1">PNG, JPG ou WebP, 4 Mo maximum</div>@error('logo')<div class="small text-danger">{{ $message }}</div>@enderror</div>
      </div>
      <div class="row g-3">
        @foreach ([['name', 'Nom de l\'entreprise', 'col-md-6', ''], ['sector', 'Secteur', 'col-md-6', 'Restauration, mode, services…'], ['city', 'Ville, quartier', 'col-md-6', ''], ['address', 'Adresse', 'col-md-6', ''], ['website', 'Site web', 'col-md-6', 'https://'], ['hours', 'Horaires', 'col-md-6', 'Lundi au samedi, 8 h à 18 h']] as [$k, $l, $col, $ph])
          <div class="{{ $col }}"><label class="form-label" for="fi-{{ $k }}">{{ $l }}</label><input id="fi-{{ $k }}" class="{{ $champ('c.'.$k) }}" wire:model="c.{{ $k }}" placeholder="{{ $ph }}">@error('c.'.$k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        @endforeach
        <div class="col-md-6"><label class="form-label" for="fi-ts">Taille de l'équipe</label><select id="fi-ts" class="form-select" wire:model="c.team_size"><option value="">—</option>@foreach (\App\Models\RecoCompany::EFFECTIFS as $e)<option>{{ $e }}</option>@endforeach</select></div>
      </div>
    </x-panel>
    <x-panel title="Présentez votre entreprise"><x-texte-editor field="c.description" label="Présentation de l’entreprise" :max="10000" :images="true" :apercu="true" :petit="false" placeholder="Présentez votre entreprise ici…" aide="Racontez votre histoire, votre savoir-faire, ce qui vous distingue. Ajoutez des photos de vos produits, de votre équipe ou de vos locaux." /></x-panel>
    @foreach (['Activité' => [['products', 'Produits et services', 'Vos offres principales, vos prix, vos meilleures ventes'], ['audience', 'Clients visés', 'Âge, lieu, habitudes, ce qu\'ils recherchent']],
      'Mission de l\'étudiant' => [['need', 'Votre besoin', 'Ce que vous attendez de ces 60 jours'], ['objectives', 'Objectifs', 'Ex. : 1 000 abonnés, 20 commandes par mois']],
      'Communication' => [['tone', 'Ton à adopter', 'Chaleureux, professionnel, jeune, tutoiement ou vouvoiement…'], ['to_avoid', 'À éviter', 'Sujets, mots ou images à ne pas utiliser']]] as $titre => $zones)
      <x-panel :title="$titre"><div class="row g-3">
        @foreach ($zones as [$k, $l, $ph])<div class="col-12"><span class="form-label d-block">{{ $l }}</span><x-texte-editor :field="'c.'.$k" :label="$l" :images="true" :placeholder="$ph" wire:key="tx-{{ $k }}" /></div>@endforeach
        @if ($titre === 'Communication')<div class="col-12"><label class="form-label" for="fi-bc">Couleurs de la marque</label><input id="fi-bc" class="form-control" wire:model="c.brand_colors" placeholder="Orange #F15A24, bleu nuit"></div>@endif
      </div></x-panel>
    @endforeach
    <x-panel title="Pages et réseaux sociaux">
      <p class="small muted">Ne donnez jamais vos mots de passe ici : ajoutez l'étudiant comme gestionnaire depuis chaque réseau.</p>
      @foreach ($pages as $i => $pg)
        <div class="row g-2 mb-3 align-items-start" wire:key="fp{{ $i }}-{{ $pg['id'] ?? 'n' }}">
          <div class="col-sm-6 col-xl-3"><select class="form-select" wire:model="pages.{{ $i }}.platform" aria-label="Réseau">@foreach (\App\Models\RecoCompany::PLATFORMS as $pf)<option>{{ $pf }}</option>@endforeach</select></div>
          <div class="col-sm-6 col-xl-3"><input class="{{ $champ('pages.'.$i.'.name') }}" wire:model="pages.{{ $i }}.name" placeholder="Nom de la page" aria-label="Nom de la page">@error('pages.'.$i.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-6 col-xl-3"><input class="{{ $champ('pages.'.$i.'.url') }}" wire:model="pages.{{ $i }}.url" placeholder="https://" aria-label="Lien de la page">@error('pages.'.$i.'.url')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-9 col-sm-4 col-xl-2"><input type="number" min="0" class="{{ $champ('pages.'.$i.'.followers_start') }}" wire:model="pages.{{ $i }}.followers_start" placeholder="Abonnés" aria-label="Abonnés au départ">@error('pages.'.$i.'.followers_start')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-3 col-sm-2 col-xl-1"><button type="button" class="btn btn-quiet btn-icon" wire:click="retirerPage({{ $i }})" aria-label="Retirer la page"><i class="fa-solid fa-xmark"></i></button></div>
        </div>
      @endforeach
      <button type="button" class="btn btn-ghost btn-sm" wire:click="ajouterPage"><i class="fa-solid fa-plus"></i>Ajouter une page</button>
    </x-panel>
    <x-panel title="Responsable">
      <div class="row g-3">@foreach ([['manager_name', 'Nom', 'col-md-4'], ['manager_role', 'Fonction', 'col-md-4'], ['manager_phone', 'WhatsApp', 'col-md-4']] as [$k, $l, $col])<div class="{{ $col }}"><label class="form-label" for="fi-{{ $k }}">{{ $l }}</label><input id="fi-{{ $k }}" class="{{ $champ('c.'.$k) }}" wire:model="c.{{ $k }}">@error('c.'.$k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>@endforeach</div>
    </x-panel>
    <div class="reco-save"><button class="btn btn-primary btn-lg" type="submit" data-attend-images wire:loading.attr="disabled" wire:target="enregistrer,logo">Enregistrer la fiche</button>@if ($errors->any())<span class="small text-danger">Corrigez les champs en rouge.</span>@endif</div>
  </form>
  <div class="stack">
    <x-panel title="Votre fiche" :sub="$co->completude().' %'"><x-bar :pct="$co->completude()" :tone="$co->completude() === 100 ? 'ok' : 'cor'" />
      <p class="small muted mt-3 mb-0">{{ $co->manquants() ? 'Il manque : '.implode(', ', $co->manquants()).'.' : 'Tout est rempli. Votre étudiant a ce qu\'il lui faut.' }}</p></x-panel>
    <x-panel title="Documents" :sub="$co->documents->count() ? $co->documents->count().' sur 20' : null">
      <p class="small muted">Logo haute qualité, charte, photos de produits, catalogue…</p>
      @foreach ($co->documents as $d)<div class="reco-day-row small" wire:key="d{{ $d->id }}"><a href="{{ route('fichier.reco.document', $d) }}" class="min-w-0"><i class="fa-solid fa-file"></i> {{ $d->title }}</a><button type="button" class="btn btn-quiet btn-sm" wire:click="retirerDocument({{ $d->id }})" wire:confirm="Retirer « {{ $d->title }} » ?" aria-label="Retirer {{ $d->title }}"><i class="fa-solid fa-trash"></i></button></div>@endforeach
      <form wire:submit="ajouterDocument" class="d-flex flex-column gap-2 mt-3">
        <input class="form-control @error('docTitre') is-invalid @enderror" wire:model="docTitre" placeholder="Nom du document" aria-label="Nom du document">@error('docTitre')<div class="small text-danger">{{ $message }}</div>@enderror
        <input type="file" class="form-control @error('doc') is-invalid @enderror" wire:model="doc" aria-label="Fichier">@error('doc')<div class="small text-danger">{{ $message }}</div>@enderror
        <button class="btn btn-ghost btn-sm" type="submit" wire:loading.attr="disabled" wire:target="doc,ajouterDocument">Ajouter le document</button>
      </form>
    </x-panel>
  </div>
</div>
