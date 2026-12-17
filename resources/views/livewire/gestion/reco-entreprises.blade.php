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
          <div class="min-w-0"><h3>{{ $co->name }}</h3><div class="small muted">{{ collect([$co->sector, $co->city])->filter()->implode(' · ') ?: 'Secteur non renseigné' }}</div></div>
          <x-pill :tone="$p ? 'ok' : ($co->active ? 'info' : 'mute')">{{ $p ? 'Attribuée' : ($co->active ? 'Disponible' : 'Désactivée') }}</x-pill>
        </div>
        <div class="small mb-2"><b>{{ $co->manager_name }}</b>@if ($co->manager_role), {{ $co->manager_role }}@endif<br><a href="{{ $co->whatsapp() }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i> {{ $co->manager_phone }}</a></div>
        <div class="d-flex flex-wrap gap-2 mb-3">@forelse ($co->pages as $pg)@if ($pg->url)<a class="file-chip" href="{{ $pg->url }}" target="_blank" rel="noopener">{{ $pg->label() }}</a>@else<span class="file-chip">{{ $pg->label() }}</span>@endif @empty<span class="small muted">Aucune page enregistrée</span>@endforelse</div>

        @if ($p)
          <div class="rounded-3 p-3" style="background:var(--soft)">
            <div class="d-flex justify-content-between gap-2"><b>{{ $p->student->user->name }}</b><span class="small muted text-nowrap">Jour {{ $p->day() }} / 60</span></div>
            <div class="small muted mb-2">{{ $p->formation->short_name }} · début le {{ $p->started_on->translatedFormat('j F Y') }}</div>
            @if ($co->lien())
              @php($msg = 'Bonjour '.$co->manager_name.', '.$p->student->user->name.' commence son RECO 60 chez '.$co->name.'. Voici votre espace pour lui confier des tâches et confirmer son travail : '.$co->lien().' — Ce lien est personnel, merci de ne pas le partager. École Virtuelle des Créatifs')
              <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-primary btn-sm" href="{{ $co->whatsapp($msg) }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i>Envoyer le lien</a>
                <button type="button" class="btn btn-ghost btn-sm" x-data="{ ok: false }" x-on:click="navigator.clipboard.writeText(@js($co->lien())).then(() => { ok = true; setTimeout(() => ok = false, 2000) })"><i class="fa-solid fa-copy"></i><span x-text="ok ? 'Copié' : 'Copier le lien'">Copier le lien</span></button>
              </div>
              <div class="small muted mt-2">{{ $co->last_access_at ? 'Ouvert par le responsable '.$co->last_access_at->diffForHumans() : 'Le responsable n\'a pas encore ouvert son lien.' }}</div>
              <div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-quiet btn-sm" wire:click="nouveauLien({{ $co->id }})" wire:confirm="Créer un nouveau lien ? L'ancien ne fonctionnera plus et il faudra renvoyer le nouveau au responsable.">Changer le lien</button><button class="btn btn-quiet btn-sm text-danger" wire:click="couperLien({{ $co->id }})" wire:confirm="Couper l'accès du responsable ?">Couper l'accès</button></div>
            @else
              <button class="btn btn-primary btn-sm" wire:click="nouveauLien({{ $co->id }})"><i class="fa-solid fa-link"></i>Créer le lien du responsable</button>
            @endif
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

  @if ($edition !== null)
    <x-modal :title="$edition ? 'Modifier l\'entreprise' : 'Nouvelle entreprise'" icon="fa-building" size="modal-lg">
      @php($champ = fn ($k) => 'form-control'.($errors->has($k) ? ' is-invalid' : ''))
      <div class="row g-3">
        <div class="col-md-6"><label class="form-label" for="co-n">Entreprise *</label><input id="co-n" class="{{ $champ('c.name') }}" wire:model="c.name">@error('c.name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-3"><label class="form-label" for="co-s">Secteur</label><input id="co-s" class="form-control" wire:model="c.sector" placeholder="Restauration…"></div>
        <div class="col-md-3"><label class="form-label" for="co-v">Ville, quartier</label><input id="co-v" class="form-control" wire:model="c.city"></div>
        <div class="col-md-6"><label class="form-label" for="co-r">Responsable *</label><input id="co-r" class="{{ $champ('c.manager_name') }}" wire:model="c.manager_name" placeholder="Nom et prénom">@error('c.manager_name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label class="form-label" for="co-f">Fonction</label><input id="co-f" class="form-control" wire:model="c.manager_role" placeholder="Directeur, gérante…"></div>
        <div class="col-md-6"><label class="form-label" for="co-t">WhatsApp *</label><input id="co-t" type="tel" class="{{ $champ('c.manager_phone') }}" wire:model="c.manager_phone" placeholder="+225 …">@error('c.manager_phone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label class="form-label" for="co-e">E-mail</label><input id="co-e" type="email" class="{{ $champ('c.manager_email') }}" wire:model="c.manager_email">@error('c.manager_email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-6"><label class="form-label" for="co-b">Besoin de l'entreprise</label><textarea id="co-b" rows="3" class="form-control" wire:model="c.need"></textarea></div>
        <div class="col-md-6"><label class="form-label" for="co-o">Objectifs</label><textarea id="co-o" rows="3" class="form-control" wire:model="c.objectives" placeholder="Ex. : 1 000 abonnés en 60 jours"></textarea></div>
        <div class="col-12"><label class="form-label" for="co-i">Notes internes <span class="small muted">(visibles de l'administration seulement)</span></label><textarea id="co-i" rows="2" class="form-control" wire:model="c.notes"></textarea></div>
        <div class="col-12"><label class="form-check"><input type="checkbox" class="form-check-input" wire:model="c.active"><span class="form-check-label">Entreprise disponible pour le RECO 60</span></label></div>
      </div>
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
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrer" wire:loading.attr="disabled" wire:target="enregistrer">Enregistrer</button></x-slot:footer>
    </x-modal>
  @endif

  @if ($cible)
    <x-modal :title="'Attribuer « '.$toutes->firstWhere('id', $cible)?->name.' »'" icon="fa-user-plus">
      @if ($attente->isEmpty())<p class="mb-0">Tous les étudiants concernés ont déjà une entreprise.</p>
      @else
        <label class="form-label" for="at-e">Étudiant</label>
        <select id="at-e" class="form-select @error('attribution.cible') is-invalid @enderror" wire:model.live="attribution.cible"><option value="">Choisir…</option>
          @foreach ($attente as $x)@php($ro = $x['student']->isReadOnly())<option value="{{ $x['student']->id }}-{{ $x['formation']->id }}" @disabled($ro)>{{ $x['student']->user->name }} — {{ $x['formation']->short_name }}{{ $ro ? ' (accès terminé : à prolonger)' : ($x['project'] ? ' (RECO lancé : '.$x['project']->name.')' : '') }}</option>@endforeach
        </select>@error('attribution.cible')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @php($choisi = $attente->first(fn ($x) => $x['student']->id.'-'.$x['formation']->id === $attribution['cible']))
        @if ($choisi && $choisi['project'])
          <p class="small muted mt-3 mb-0">Ce RECO 60 a débuté le {{ $choisi['project']->started_on->translatedFormat('j F Y') }} : sa date et son journal sont conservés.</p>
        @else
          <label class="form-label mt-3" for="at-d">Début des 60 jours</label>
          <input id="at-d" type="date" class="form-control @error('attribution.debut') is-invalid @enderror" wire:model="attribution.debut">@error('attribution.debut')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @endif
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
