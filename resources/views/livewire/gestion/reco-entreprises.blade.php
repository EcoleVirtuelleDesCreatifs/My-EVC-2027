<div>
  @include('livewire.gestion._reco-onglets', ['actif' => 'entreprises'])
  <div class="stat-grid mb-4">
    <x-kpi label="Entreprises" :value="$toutes->count()" icon="fa-building" tone="info" :sub="$toutes->sum(fn ($c) => $c->pages->count()).' page(s) gérée(s)'" />
    <x-kpi label="Avec un étudiant" :value="$toutes->filter->current->count()" icon="fa-user-check" tone="ok" />
    <x-kpi label="Disponibles" :value="$toutes->filter(fn ($c) => $c->active && ! $c->current)->count()" icon="fa-building-circle-check" tone="lav" />
    <x-kpi label="Étudiants en attente" :value="$attente->count()" icon="fa-user-clock" :tone="$attente->count() ? 'warn' : 'ok'" />
  </div>
  <div class="filters-row mb-3">
    <label class="search-field mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Entreprise, responsable, étudiant…" wire:model.live.debounce.300ms="q" aria-label="Rechercher une entreprise"></label>
    <select class="form-select" wire:model.live="etat" aria-label="État"><option value="">Toutes</option><option value="libre">Disponibles</option><option value="attribuee">Avec un étudiant</option><option value="inactive">Désactivées</option></select>
    <button class="btn btn-primary d-sm-none" wire:click="nouvelle"><i class="fa-solid fa-plus"></i>Ajouter une entreprise</button>
  </div>

  <div class="reco-cos">
    @foreach ($items as $co)
      @php($p = $co->current)
      <section class="panel reco-co m-0" wire:key="co{{ $co->id }}"><div class="panel-b">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
          <div class="min-w-0 flex-grow-1 d-flex gap-2">@if ($co->logoUrl())<img src="{{ $co->logoUrl() }}" alt="" class="reco-logo" loading="lazy">@endif<div class="min-w-0"><h3><button type="button" class="rc-nom" wire:click="voir({{ $co->id }})">{{ $co->name }}</button></h3><div class="small muted">{{ collect([$co->sector, $co->city])->filter()->implode(' · ') ?: 'Secteur non renseigné' }}</div></div></div>
          <x-pill :tone="$p ? 'ok' : ($co->active ? 'info' : 'mute')">{{ $p ? 'Attribuée' : ($co->active ? 'Disponible' : 'Désactivée') }}</x-pill>
        </div>
        <div class="small mb-2"><b>{{ $co->manager_name }}</b>@if ($co->manager_role), {{ $co->manager_role }}@endif<br><a href="{{ $co->whatsapp() }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> {{ $co->manager_phone }}</a></div>
        <div class="d-flex flex-wrap gap-2 mb-3">@forelse ($co->pages as $pg)@if ($pg->url)<a class="file-chip" href="{{ $pg->url }}" target="_blank" rel="noopener">{{ $pg->label() }}</a>@else<span class="file-chip">{{ $pg->label() }}</span>@endif @empty<span class="small muted">Aucune page enregistrée</span>@endforelse</div>

        <button type="button" class="btn btn-ghost btn-sm w-100 mb-3" wire:click="voir({{ $co->id }})"><i class="fa-solid fa-address-card"></i>Voir la fiche complète · {{ $co->completude() }} %</button>
        @can('admin.actualites')
          <div class="rounded-3 p-3 mb-2" style="background:var(--soft)">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-2"><b class="small">Article de présentation</b>@if ($art = $co->article)<x-pill :tone="$art->enLigne() ? 'ok' : ($art->published_at ? 'info' : 'warn')">{{ $art->enLigne() ? 'En ligne' : ($art->published_at ? 'Programmé' : 'Brouillon') }}</x-pill>@else<x-pill tone="mute">À écrire</x-pill>@endif</div>
            <div class="d-flex flex-wrap gap-2">
              <a class="btn {{ $co->article ? 'btn-ghost' : 'btn-primary' }} btn-sm" href="{{ $co->article ? route('admin.actualite.modifier', $co->article->id) : route('admin.actualite.nouvelle', ['entreprise' => $co->id]) }}" wire:navigate><i class="fa-solid fa-pen-nib"></i>{{ $co->article ? 'Modifier l’article' : 'Rédiger l’article' }}</a>
              @if ($co->article?->enLigne())<a class="btn btn-quiet btn-sm" href="{{ route('site.actualite', $co->article) }}" target="_blank" rel="noopener">Voir sur le site</a>@endif
            </div>
          </div>
        @endcan
        @php([$etat, $ton] = $co->etatResponsable())
        <div class="rounded-3 p-3 mb-2" style="background:var(--soft)">
          <div class="d-flex justify-content-between align-items-center gap-2 mb-1"><b class="small">Responsable</b><x-pill :tone="$ton">{{ $etat }}</x-pill></div>
          @if ($co->user_id)
            <div class="small muted">{{ $co->last_access_at ? 'vu '.$co->last_access_at->diffForHumans() : 'pas encore connecté' }}</div>
            <button class="btn btn-quiet btn-sm mt-2" wire:click="basculerAcces({{ $co->id }})" wire:confirm="{{ $co->user->status === 'suspendu' ? 'Rétablir' : 'Couper' }} l'accès de {{ $co->manager_name }} ?">{{ $co->user->status === 'suspendu' ? 'Rétablir l\'accès' : 'Couper l\'accès' }}</button>
          @elseif ($co->lien() && ! $co->declined_at && ! $co->invitationExpiree())
            <div class="small muted mb-2">Créée {{ $co->invited_at->diffForHumans() }}{{ $co->last_access_at ? ', ouverte '.$co->last_access_at->diffForHumans() : ', pas encore ouverte' }}</div>
            <div class="d-flex flex-wrap gap-2">
              <a class="btn btn-primary btn-sm" href="{{ $co->whatsapp($co->messageInvitation()) }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i>Envoyer l'invitation</a>
              <button type="button" class="btn btn-ghost btn-sm" x-data="{ ok: false }" x-on:click="navigator.clipboard.writeText(@js($co->lien())).then(() => { ok = true; setTimeout(() => ok = false, 2000) })"><span x-text="ok ? 'Copié' : 'Copier le lien'">Copier le lien</span></button>
              <button class="btn btn-quiet btn-sm" wire:click="annulerInvitation({{ $co->id }})" wire:confirm="Annuler cette invitation ? Le lien ne fonctionnera plus.">Annuler</button>
            </div>
          @else
            @if ($co->declined_reason)<div class="small muted mb-2">Motif : {{ $co->declined_reason }}</div>@endif
            @if ($co->active)<button class="btn btn-primary btn-sm" wire:click="inviter({{ $co->id }})" @if ($co->manager_email) wire:confirm="Envoyer l'invitation par e-mail à {{ $co->manager_email }} ?" @endif><i class="fa-solid fa-paper-plane"></i>{{ $co->invited_at ? 'Inviter à nouveau' : 'Inviter le responsable' }}</button>@endif
          @endif
        </div>
        @if ($p)
          <div class="rounded-3 p-3" style="background:var(--soft)">
            <div class="d-flex justify-content-between gap-2"><b>{{ $p->student->user->name }}</b><span class="small muted text-nowrap">Jour {{ $p->day() }} / 60</span></div>
            <div class="small muted">{{ $p->formation->short_name }} · début le {{ $p->started_on->translatedFormat('j F Y') }}</div>
          </div>
        @endif
        @php($passes = $co->projects->reject(fn ($x) => $p && $x->id === $p->id))
        @if ($passes->isNotEmpty())<details class="small mt-2"><summary>Historique ({{ $passes->count() }})</summary>@foreach ($passes as $x)<div class="mt-1">{{ $x->student->user->name }} — {{ $x->statusLabel() }}@if ($x->ended_reason) : {{ $x->ended_reason }}@endif</div>@endforeach</details>@endif

        <div class="rc-foot">
          @if ($p)
            <a class="btn btn-ghost btn-sm" href="{{ route('admin.reco.fiche', $p) }}" wire:navigate>Voir le suivi</a>
            <button class="btn btn-quiet btn-sm" wire:click="demanderFin({{ $p->id }})">Mettre fin</button>
          @elseif ($co->active)
            <button class="btn btn-primary btn-sm" wire:click="choisirEtudiant({{ $co->id }})"><i class="fa-solid fa-user-plus"></i>Attribuer</button>
          @endif
          <button class="btn btn-quiet btn-sm" wire:click="editer({{ $co->id }})"><i class="fa-solid fa-pen"></i>Modifier</button>
          @if ($co->projects->isEmpty())<button class="btn btn-quiet btn-sm text-danger" wire:click="supprimer({{ $co->id }})" wire:confirm="Supprimer définitivement « {{ $co->name }} » ?" aria-label="Supprimer {{ $co->name }}"><i class="fa-solid fa-trash"></i></button>@endif
        </div>
      </div></section>
    @endforeach
  </div>
  @if ($items->isEmpty())<x-panel><x-empty :title="$toutes->isEmpty() ? 'Aucune entreprise' : 'Aucun résultat'" :text="$toutes->isEmpty() ? 'Ajoutez la première entreprise partenaire, puis attribuez-la à un étudiant.' : 'Modifiez votre recherche ou votre filtre.'" /></x-panel>@endif

  @if ($detail)
    <x-modal title="Fiche de l'entreprise" icon="fa-address-card" size="modal-xl">
      @include('livewire.gestion._reco-entreprise-fiche', ['co' => $detail])
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Fermer</button><button class="btn btn-primary" wire:click="editer({{ $detail->id }})"><i class="fa-solid fa-pen"></i>Modifier</button></x-slot:footer>
    </x-modal>
  @endif

  @if ($edition !== null)
    <x-modal :title="$edition ? 'Modifier la fiche' : 'Nouvelle entreprise'" icon="fa-building" size="modal-xl">
      @php($champ = fn ($k) => 'form-control'.($errors->has($k) ? ' is-invalid' : ''))
      @if (! $edition)<p class="small muted">Seuls les champs marqués * sont obligatoires. Le responsable pourra compléter le reste depuis son espace.</p>@endif
      <div class="d-flex flex-wrap align-items-center gap-3 mb-4">
        @if ($logo && in_array(strtolower($logo->getClientOriginalExtension()), ['jpg', 'jpeg', 'png', 'webp'], true))<img src="{{ $logo->temporaryUrl() }}" alt="Nouveau logo" class="reco-logo xl">@elseif ($editee?->logoUrl())<img src="{{ $editee->logoUrl() }}" alt="Logo" class="reco-logo xl">@else<span class="reco-logo xl"><i class="fa-solid fa-image"></i></span>@endif
        <div><input type="file" id="co-l" class="visually-hidden" wire:model="logo" accept="image/png,image/jpeg,image/webp"><label for="co-l" class="btn btn-ghost btn-sm mb-0">{{ $editee?->logo_path ? 'Changer le logo' : 'Ajouter le logo' }}</label>@if ($editee?->logo_path) <button type="button" class="btn btn-quiet btn-sm" wire:click="retirerLogo" wire:confirm="Retirer le logo ?">Retirer</button>@endif
          <div class="small muted mt-1">PNG, JPG ou WebP, 4 Mo maximum</div>@error('logo')<div class="small text-danger">{{ $message }}</div>@enderror</div>
      </div>
      @foreach ([
        'Identité' => [['name', 'Entreprise *', 'col-md-6', ''], ['sector', 'Secteur', 'col-md-6', 'Restauration…'], ['city', 'Ville, quartier', 'col-md-6', ''], ['address', 'Adresse', 'col-md-6', ''], ['website', 'Site web', 'col-md-6', 'https://'], ['hours', 'Horaires', 'col-md-6', 'Lundi au samedi, 8 h à 18 h']],
        'Responsable' => [['manager_name', 'Responsable *', 'col-md-6', 'Nom et prénom'], ['manager_role', 'Fonction', 'col-md-6', 'Directeur, gérante…'], ['manager_phone', 'WhatsApp *', 'col-md-6', '+225 …'], ['manager_email', 'E-mail', 'col-md-6', '']],
        'Activité' => [['description', 'Présentation', 'col-12', 'Que fait l\'entreprise ? Depuis quand ?'], ['products', 'Produits et services', 'col-md-6', ''], ['audience', 'Clients visés', 'col-md-6', '']],
        'Mission de l\'étudiant' => [['need', 'Besoin', 'col-md-6', ''], ['objectives', 'Objectifs', 'col-md-6', 'Ex. : 1 000 abonnés en 60 jours']],
        'Communication' => [['tone', 'Ton à adopter', 'col-md-6', ''], ['to_avoid', 'À éviter', 'col-md-6', ''], ['brand_colors', 'Couleurs de la marque', 'col-12', 'Orange #F15A24, bleu nuit']],
      ] as $titre => $zones)
        <h3 class="h6 mt-4">{{ $titre }}</h3>
        <div class="row g-3">
          @foreach ($zones as [$k, $l, $col, $ph])
            <div class="{{ $col }}"><label class="form-label" for="co-{{ $k }}">{{ $l }}</label>
              @if (in_array($k, ['description', 'products', 'audience', 'need', 'objectives', 'tone', 'to_avoid'], true))<textarea id="co-{{ $k }}" rows="3" class="{{ $champ('c.'.$k) }}" wire:model="c.{{ $k }}" placeholder="{{ $ph }}"></textarea>
              @else<input id="co-{{ $k }}" type="{{ ['manager_phone' => 'tel', 'manager_email' => 'email'][$k] ?? 'text' }}" class="{{ $champ('c.'.$k) }}" wire:model="c.{{ $k }}" placeholder="{{ $ph }}">@endif
              @error('c.'.$k)<div class="invalid-feedback">{{ $message }}</div>@enderror
              @if ($k === 'manager_email' && $editee?->user)<div class="small muted mt-1">Adresse de contact. Le responsable se connecte avec {{ $editee->user->email }}.</div>@endif</div>
          @endforeach
          @if ($titre === 'Identité')<div class="col-md-6"><label class="form-label" for="co-ts">Taille de l'équipe</label><select id="co-ts" class="form-select" wire:model="c.team_size"><option value="">—</option>@foreach (\App\Models\RecoCompany::EFFECTIFS as $e)<option>{{ $e }}</option>@endforeach</select></div>@endif
        </div>
      @endforeach
      <h3 class="h6 mt-4">Pages à gérer</h3>
      @foreach ($pages as $i => $pg)
        <div class="row g-2 mb-3 align-items-start" wire:key="pg{{ $i }}-{{ $pg['id'] ?? 'n' }}">
          <div class="col-sm-3"><select class="form-select" wire:model="pages.{{ $i }}.platform" aria-label="Plateforme">@foreach (\App\Models\RecoCompany::PLATFORMS as $pf)<option>{{ $pf }}</option>@endforeach</select></div>
          <div class="col-sm-3"><input class="{{ $champ('pages.'.$i.'.name') }}" wire:model="pages.{{ $i }}.name" placeholder="Nom de la page" aria-label="Nom de la page">@error('pages.'.$i.'.name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-sm-3"><input class="{{ $champ('pages.'.$i.'.url') }}" wire:model="pages.{{ $i }}.url" placeholder="https://" aria-label="Lien de la page">@error('pages.'.$i.'.url')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-9 col-sm-2"><input type="number" min="0" class="{{ $champ('pages.'.$i.'.followers_start') }}" wire:model="pages.{{ $i }}.followers_start" placeholder="Abonnés" aria-label="Abonnés au départ">@error('pages.'.$i.'.followers_start')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-3 col-sm-1"><button type="button" class="btn btn-quiet btn-icon" wire:click="retirerPage({{ $i }})" aria-label="Retirer la page"><i class="fa-solid fa-xmark"></i></button></div>
        </div>
      @endforeach
      <button type="button" class="btn btn-ghost btn-sm" wire:click="ajouterPage"><i class="fa-solid fa-plus"></i>Ajouter une page</button>
      @if ($editee)
        <h3 class="h6 mt-4">Documents ({{ $editee->documents->count() }} sur 20)</h3>
        @foreach ($editee->documents as $d)<div class="reco-day-row small" wire:key="ed{{ $d->id }}"><a href="{{ route('fichier.reco.document', $d) }}" class="min-w-0"><i class="fa-solid fa-file"></i> {{ $d->title }}</a><button type="button" class="btn btn-quiet btn-sm" wire:click="retirerDocument({{ $d->id }})" wire:confirm="Retirer « {{ $d->title }} » ?" aria-label="Retirer {{ $d->title }}"><i class="fa-solid fa-trash"></i></button></div>@endforeach
        <div class="row g-2 mt-1 align-items-start">
          <div class="col-md-5"><input class="{{ $champ('docTitre') }}" wire:model="docTitre" placeholder="Nom du document" aria-label="Nom du document">@error('docTitre')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-md-5"><input type="file" class="{{ $champ('doc') }}" wire:model="doc" aria-label="Fichier">@error('doc')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-md-2"><button type="button" class="btn btn-ghost w-100" wire:click="ajouterDocument" wire:loading.attr="disabled" wire:target="doc,ajouterDocument">Ajouter</button></div>
        </div>
      @endif
      <h3 class="h6 mt-4">Administration</h3>
      <label class="form-label" for="co-i">Notes internes <span class="small muted">(visibles de l'administration seulement)</span></label><textarea id="co-i" rows="2" class="form-control mb-3" wire:model="c.notes"></textarea>
      <label class="form-check"><input type="checkbox" class="form-check-input" wire:model="c.active"><span class="form-check-label">Entreprise disponible pour le RECO 60</span></label>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrer" wire:loading.attr="disabled" wire:target="enregistrer,logo">Enregistrer</button></x-slot:footer>
    </x-modal>
  @endif

  @if ($cible)
    <x-modal :title="'Attribuer « '.$toutes->firstWhere('id', $cible)?->name.' »'" icon="fa-user-plus">
      @if ($attente->isEmpty())<p class="mb-0">Tous les étudiants concernés ont déjà une entreprise.</p>
      @else
        <label class="form-label" for="at-e">Étudiant</label>
        <select id="at-e" class="form-select @error('attribution.cible') is-invalid @enderror" wire:model.live="attribution.cible"><option value="">Choisir…</option>
          @foreach ($attente as $x)<option value="{{ $x['student']->id }}-{{ $x['formation']->id }}">{{ $x['student']->user->name }} — {{ $x['formation']->short_name }}{{ $x['project'] ? ' (RECO lancé : '.$x['project']->name.')' : '' }}</option>@endforeach
        </select>@error('attribution.cible')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @php($choisi = $attente->first(fn ($x) => $x['student']->id.'-'.$x['formation']->id === $attribution['cible']))
        @if ($choisi && $choisi['project'])
          <p class="small muted mt-3 mb-0">Ce RECO 60 a débuté le {{ $choisi['project']->started_on->translatedFormat('j F Y') }} : sa date et son journal sont conservés.</p>
        @else
          <label class="form-label mt-3" for="at-d">Début des 60 jours</label>
          <input id="at-d" type="date" class="form-control @error('attribution.debut') is-invalid @enderror" wire:model="attribution.debut">@error('attribution.debut')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
        @unless ($toutes->firstWhere('id', $cible)?->user_id)<div class="alert-strip as-warn mt-3"><i class="fa-solid fa-triangle-exclamation"></i><span>Le responsable n'a pas encore accepté l'invitation : l'étudiant ne recevra aucune tâche avant.</span></div>@endunless
        <p class="small muted mt-3 mb-0">L'étudiant est prévenu par notification et par e-mail.</p>
      @endif
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button>@if ($attente->isNotEmpty())<button class="btn btn-primary" wire:click="attribuer" wire:loading.attr="disabled" wire:target="attribuer">Attribuer</button>@endif</x-slot:footer>
    </x-modal>
  @endif

  @if ($fin)
    <x-modal title="Mettre fin à l'attribution" icon="fa-building-circle-xmark">
      <p>L'historique est conservé. L'entreprise redevient disponible et l'étudiant, prévenu par e-mail, repasse en attente.</p>
      <label class="form-label" for="fi-m">Motif</label><input id="fi-m" class="form-control @error('motif') is-invalid @enderror" wire:model="motif" placeholder="Ex. : l'entreprise s'est retirée">@error('motif')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-danger" wire:click="mettreFin">Mettre fin</button></x-slot:footer>
    </x-modal>
  @endif
</div>
