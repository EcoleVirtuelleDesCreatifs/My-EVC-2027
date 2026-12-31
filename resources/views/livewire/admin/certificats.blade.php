<div>
  @error('delivrer')<div class="alert-strip as-warn mb-3" role="alert">{{ $message }}</div>@enderror
  @error('registre')<div class="alert-strip as-warn mb-3" role="alert">{{ $message }}</div>@enderror
  <div class="ce-tete">
    <ul class="nav nav-tabs border-0">
      <li class="nav-item"><button class="nav-link {{ $onglet === 'eligibles' ? 'active' : '' }}" wire:click="$set('onglet','eligibles')">Suivi de l'éligibilité</button></li>
      <li class="nav-item"><button class="nav-link {{ $onglet === 'delivres' ? 'active' : '' }}" wire:click="$set('onglet','delivres')">Certificats délivrés <span class="tab-n">{{ $issued->count() }}</span></button></li>
    </ul>
    <button type="button" class="btn btn-ghost btn-sm" wire:click="synchroniser" wire:loading.attr="disabled" wire:target="synchroniser"><i class="fa-solid fa-rotate"></i>Actualiser le registre</button>
  </div>
  @if ($onglet === 'eligibles')
    <div class="ce-etats" role="group" aria-label="Filtrer par situation">
      @foreach (['eligible' => ['Éligibles', 'À transmettre au registre', 'fa-circle-check'], 'encours' => ['Éligibilité en cours', 'Des conditions restent à remplir', 'fa-hourglass-half'], 'transmis' => ['Chez le registre', 'En attente de publication', 'fa-paper-plane'], 'certifie' => ['Certifiés', 'Certificat délivré', 'fa-award']] as $k => [$t, $d, $ic])
        <button type="button" class="ce-etat {{ $k }} {{ $etat === $k ? 'on' : '' }}" aria-pressed="{{ $etat === $k ? 'true' : 'false' }}" wire:click="$set('etat','{{ $etat === $k ? '' : $k }}')"><i class="fa-solid {{ $ic }}" aria-hidden="true"></i><b>{{ $compteurs[$k] ?? 0 }}</b><span>{{ $t }}<small>{{ $d }}</small></span></button>
      @endforeach
    </div>
  @endif
  <div class="filters-row mb-3">
    @if ($onglet === 'eligibles')<label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom ou matricule…" wire:model.live.debounce.300ms="q" aria-label="Rechercher un étudiant"></label>@endif
    <select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>
  </div>
  @if ($onglet === 'eligibles')
    <div class="ce-liste" wire:loading.class="wire-loading" wire:target="etat,q,formation,onglet">
      @forelse ($eligibles as $row)
        @php([$s, $f, $e, $acquis] = [$row['s'], $row['f'], $row['e'], array_keys(array_filter($row['e']['checks']))])
        <article class="ce-carte {{ $e['etat'] }}" wire:key="certificat-{{ $s->id }}-{{ $f->id }}">
          <div class="ce-qui">
            <a class="et-photo" href="{{ route('admin.etudiant', $s) }}" wire:navigate tabindex="-1" aria-hidden="true"><x-avatar liste :src="$s->photoUrl()" :name="$s->user->name" /><span class="rep rep-{{ $e['etat'] }}"><i class="fa-solid {{ $e['icone'] }}"></i></span></a>
            <div><h3><a class="link-plain" href="{{ route('admin.etudiant', $s) }}" wire:navigate>{{ $s->user->name }}</a></h3>
              <div class="small muted mono">{{ $s->matricule }}</div>
              <div class="d-flex flex-wrap gap-2 mt-2"><x-fchip :code="$f->code" /><x-pill :tone="$e['ton']" :nodot="true" class="tag-test"><i class="fa-solid {{ $e['icone'] }}"></i>{{ $e['libelle'] }}</x-pill></div>
              <div class="small muted mt-2">{{ $s->user->email_verified_at ? 'Compte activé' : 'En attente d\'activation' }}</div></div>
          </div>
          <div class="ce-cond">
            @if ($row['cert'])
              <p class="mb-1">Certificat <b class="mono">{{ $row['cert']->code }}</b></p><p class="small muted mb-0">Délivré le {{ $row['cert']->issued_on->translatedFormat('j F Y') }}, appréciation « {{ $row['cert']->appreciation }} »</p>
            @else
              <div class="ce-jauge"><b>{{ $e['ok'] }} condition{{ $e['ok'] > 1 ? 's' : '' }} sur {{ $e['total'] }}</b><div class="elig-bar"><i style="width:{{ round($e['ok'] / max(1, $e['total']) * 100) }}%"></i></div></div>
              <div class="ce-cols">
                @if ($e['manque'])<div><h4>Il reste</h4><ul class="elig-l">@foreach ($e['manque'] as $l)<li class="non"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>{{ $l }}</li>@endforeach</ul></div>@endif
                @if ($acquis)<div><h4>Déjà rempli</h4><ul class="elig-l">@foreach ($acquis as $l)<li class="ok"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>{{ $l }}</li>@endforeach</ul></div>@endif
              </div>
            @endif
          </div>
          <div class="ce-act">
            @if ($row['cert'])
              <a class="btn btn-ghost btn-sm" href="{{ route('pdf.certificat', $row['cert']) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Voir le PDF</a>
            @elseif ($e['etat'] === 'transmis')
              <span class="small muted">{{ $row['request']->reference ?? 'Référence attribuée à la délivrance' }}</span>
            @elseif ($e['etat'] === 'eligible')
              <button class="btn btn-primary btn-sm" type="button" wire:click="ouvrir({{ $s->id }}, {{ $f->id }})" wire:loading.attr="disabled" wire:target="ouvrir,confirmer"><i class="fa-solid fa-award"></i>Transmettre au registre</button>
            @else
              <button class="btn btn-ghost btn-sm" type="button" wire:click="ouvrir({{ $s->id }}, {{ $f->id }})" wire:loading.attr="disabled" wire:target="ouvrir,confirmer" title="Transmettre le dossier et ses conditions manquantes au contrôle du registre">Décision du jury</button>
            @endif
          </div>
        </article>
      @empty
        <x-panel><x-empty title="Aucun étudiant ici" :text="$etat || $q ? 'Changez de situation ou effacez la recherche.' : null" /></x-panel>
      @endforelse
    </div>
  @else
    <div class="ce-delivres">
      @forelse ($issued as $c)
        <article class="ce-deliv" wire:key="delivre-{{ $c->id }}">
          <x-avatar liste :src="$c->student->photoUrl()" :name="$c->student->user->name" />
          <div class="min-w-0"><h3>{{ $c->student->user->name }}</h3><div class="d-flex flex-wrap gap-2 align-items-center"><x-fchip :code="$c->formation->code" /><span class="small mono">{{ $c->code }}</span></div>
            <p class="small muted mb-2 mt-1">{{ $c->issued_on->translatedFormat('j M Y') }}, « {{ $c->appreciation }} »<br>{{ $c->registryRequest?->statusLabel() ?? 'Document local antérieur au raccordement' }}</p>
            <div class="d-flex flex-wrap gap-2">
              @if (! $c->registryRequest || $c->registryRequest->status === 'publie')<a class="btn btn-ghost btn-sm" href="{{ route('pdf.certificat', $c) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>PDF</a>@endif
              <a class="btn btn-quiet btn-sm" href="{{ route('certificat.verifier', ['reference' => $c->code]) }}" target="_blank" rel="noopener"><i class="fa-solid fa-shield-halved"></i>Vérifier</a></div></div>
        </article>
      @empty
        <x-panel><x-empty title="Aucun certificat délivré" /></x-panel>
      @endforelse
    </div>
  @endif
  <p class="small muted mt-4 mb-0">Les certificats sont délivrés et publiés par le registre officiel. MY EVC transmet les dossiers et récupère les PDF publiés sans les recréer.</p>
  @if ($delivrer)
    <div wire:key="jury-{{ $delivrer }}">
    <x-modal title="Transmettre au registre officiel" icon="fa-award">
      <p class="small">Le dossier et les conditions remplies ou manquantes seront transmis au registre. Le contrôle pédagogique, l’approbation et la publication y restent obligatoires. L’étudiant recevra son e-mail uniquement après publication du PDF officiel.</p>
      @error('registre')<div class="alert alert-danger small" role="alert"><i class="fa-solid fa-circle-exclamation me-1"></i>{{ $message }}</div>@enderror
      @php($manquantes = collect($delivrerChecks)->filter(fn ($ok) => ! $ok))
      @if ($delivrerChecks)
        <ul class="elig-l mb-3">@foreach (collect($delivrerChecks)->sort() as $label => $ok)<li class="{{ $ok ? 'ok' : 'non' }}"><i class="fa-solid {{ $ok ? 'fa-circle-check' : 'fa-circle-xmark' }}" aria-hidden="true"></i>{{ $label }}</li>@endforeach</ul>
      @endif
      @if ($manquantes->isNotEmpty())
        <div class="alert alert-warning small" role="alert"><i class="fa-solid fa-triangle-exclamation me-1"></i><b>Conditions manquantes :</b> {{ $manquantes->keys()->implode(', ') }}.</div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="confirmer-manquants" wire:model="confirmerManquants"><label class="form-check-label small" for="confirmer-manquants">Je confirme transmettre ce dossier au jury <b>malgré {{ $manquantes->count() }} condition(s) manquante(s)</b>.</label></div>
        @error('confirmerManquants')<div class="small text-danger" role="alert">{{ $message }}</div>@enderror
      @endif
      <label class="form-label">Appréciation du jury</label>
      <select class="form-select" wire:model="appreciation">@foreach (['Excellent', 'Très bien', 'Bien', 'Acquis'] as $a)<option>{{ $a }}</option>@endforeach</select>
      @error('appreciation')<div class="small text-danger" role="alert">{{ $message }}</div>@enderror
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal" wire:loading.attr="disabled" wire:target="confirmer">Annuler</button><button type="button" class="btn btn-primary" wire:click="confirmer" wire:loading.attr="disabled" wire:target="confirmer"><i class="fa-solid fa-award"></i><span wire:loading.remove wire:target="confirmer">Transmettre le dossier</span><span wire:loading wire:target="confirmer">Transmission en cours…</span></button></x-slot:footer>
    </x-modal>
    </div>
  @endif
</div>
