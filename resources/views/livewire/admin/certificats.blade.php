<div>
  @error('delivrer')<div class="alert-strip as-warn mb-3" role="alert">{{ $message }}</div>@enderror
  @error('registre')<div class="alert-strip as-warn mb-3" role="alert">{{ $message }}</div>@enderror
  <div class="ce-tete">
    <ul class="nav nav-tabs border-0">
      <li class="nav-item"><button class="nav-link {{ $onglet === 'eligibles' ? 'active' : '' }}" wire:click="$set('onglet','eligibles')">Suivi de l'éligibilité</button></li>
      <li class="nav-item"><button class="nav-link {{ $onglet === 'delivres' ? 'active' : '' }}" wire:click="$set('onglet','delivres')">Certificats délivrés <span class="tab-n">{{ $nDelivres }}</span></button></li>
    </ul>
    <button type="button" class="btn btn-ghost btn-sm" wire:click="synchroniser" wire:loading.attr="disabled" wire:target="synchroniser"><i class="fa-solid fa-rotate"></i>Actualiser le registre</button>
  </div>
  @if ($onglet === 'eligibles')
    <div class="ce-etats" role="group" aria-label="Filtrer par situation">
      @foreach (['eligible' => ['Éligibles', 'À transmettre au registre', 'fa-circle-check'], 'encours' => ['Éligibilité en cours', 'Des conditions restent à remplir', 'fa-hourglass-half'], 'transmis' => ['Chez le registre', 'En attente de publication', 'fa-paper-plane'], 'certifie' => ['Certifiés', 'Certificat délivré', 'fa-award']] as $k => [$t, $d, $ic])
        <button type="button" class="ce-etat {{ $k }} {{ $etat === $k ? 'on' : '' }}" aria-pressed="{{ $etat === $k ? 'true' : 'false' }}" wire:click="$set('etat','{{ $etat === $k ? '' : $k }}')"><i class="fa-solid {{ $ic }}" aria-hidden="true"></i><b>{{ $compteurs[$k] ?? 0 }}</b><span>{{ $t }}<small>{{ $d }}</small></span></button>
      @endforeach
    </div>
    @if (($compteurs['ecarte'] ?? 0) || $etat === 'ecarte')
      <p class="ce-ecartes"><button type="button" class="btn btn-quiet btn-sm" wire:click="$set('etat','{{ $etat === 'ecarte' ? '' : 'ecarte' }}')"><i class="fa-solid {{ $etat === 'ecarte' ? 'fa-arrow-left' : 'fa-user-slash' }}"></i>{{ $etat === 'ecarte' ? 'Revenir au suivi' : 'Voir les étudiants retirés ('.$compteurs['ecarte'].')' }}</button></p>
    @endif
  @endif
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom ou matricule…" wire:model.live.debounce.300ms="q" aria-label="Rechercher un étudiant"></label>
    <select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>
    @if ($onglet === 'delivres' && $annees->count() > 1)<select class="form-select" wire:model.live="annee" aria-label="Année"><option value="">Toutes les années</option>@foreach ($annees as $an)<option>{{ $an }}</option>@endforeach</select>@endif
  </div>
  @if ($onglet === 'eligibles')
    @if ($assiduite && $assiduite['reste'] + $assiduite['faits'])
      <div class="ce-assid"><i class="fa-solid fa-user-check" aria-hidden="true"></i><p class="mb-0">@if ($assiduite['reste'])<b>Assiduité</b> : la condition suit les présences relevées pour {{ $assiduite['reste'] }} étudiant{{ $assiduite['reste'] > 1 ? 's' : '' }}{{ $assiduite['faits'] ? ', et elle est validée par l’administration pour '.$assiduite['faits'] : '' }}.@else<b>Assiduité validée par l’administration</b> pour {{ $assiduite['faits'] > 1 ? 'les '.$assiduite['faits'].' étudiants' : 'l’étudiant' }} en cours de formation.@endif</p>
        @if ($assiduite['reste'])<button type="button" class="btn btn-ghost btn-sm" wire:click="validerAssiduite" wire:confirm="Valider la condition d’assiduité pour {{ $assiduite['reste'] }} étudiant(s) ? Leurs présences relevées ne changent pas ; la condition est remplie par décision de l’administration.">Valider pour tous</button>@endif
        @if ($assiduite['faits'])<button type="button" class="btn btn-quiet btn-sm" wire:click="validerAssiduite(false)" wire:confirm="Annuler la validation ? La condition dépendra de nouveau des présences relevées.">Annuler la validation</button>@endif</div>
    @endif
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
            @if ($e['etat'] === 'ecarte')
              @php($pivot = $s->formations->firstWhere('id', $f->id)->pivot)
              <p class="mb-1">Retiré de la liste le {{ \Illuminate\Support\Carbon::parse($pivot->certificat_ecarte_at)->translatedFormat('j F Y') }}</p>@if ($pivot->certificat_ecarte_motif)<p class="small muted mb-0">Motif : {{ $pivot->certificat_ecarte_motif }}</p>@endif
            @elseif ($row['cert'])
              <p class="mb-1">Certificat <b class="mono">{{ $row['cert']->code }}</b></p><p class="small muted mb-0">Délivré le {{ $row['cert']->issued_on->translatedFormat('j F Y') }}, appréciation « {{ $row['cert']->appreciation }} »</p>
            @else
              <div class="ce-jauge"><b>{{ $e['ok'] }} condition{{ $e['ok'] > 1 ? 's' : '' }} sur {{ $e['total'] }}</b><div class="elig-bar"><i style="width:{{ round($e['ok'] / max(1, $e['total']) * 100) }}%"></i></div></div>
              <div class="ce-cols">
                @if ($e['manque'])<div><h4>Il reste</h4><ul class="elig-l">@foreach ($e['manque'] as $l)<li class="non"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>{{ $l }}</li>@endforeach</ul></div>@endif
                @if ($acquis)<div><h4>Déjà rempli</h4><ul class="elig-l">@foreach ($acquis as $l)<li class="ok"><i class="fa-solid fa-circle-check" aria-hidden="true"></i>{{ $l }}</li>@endforeach</ul></div>@endif
              </div>
              @if ($e['etat'] === 'encours')
                @php($der = $relances->get($s->matricule)?->first())
                <div class="ce-rel"><b>Relancer sur ces conditions</b>
                  @if ($row['wa'])<a class="btn btn-wa btn-sm" href="{{ $row['wa'] }}" target="_blank" rel="noopener" wire:click="noterRelance('{{ $s->id }}-{{ $f->id }}')" title="Ouvrir WhatsApp avec le message prêt"><i class="fa-brands fa-whatsapp"></i>WhatsApp</a>@else<span class="small muted">Numéro WhatsApp absent</span>@endif
                  <button type="button" class="btn btn-ghost btn-sm" wire:click="relancerEligibilite('{{ $s->id }}-{{ $f->id }}')" wire:loading.attr="disabled" wire:target="relancerEligibilite('{{ $s->id }}-{{ $f->id }}')" wire:confirm="Envoyer un e-mail de relance à {{ $s->user->name }} ({{ $s->user->email }}) ?"><i class="fa-solid fa-envelope"></i>E-mail</button>
                  @if ($der)<small class="muted">Dernière relance : {{ $der->created_at->translatedFormat('j M à H\hi') }}, {{ str_ends_with($der->action, 'WhatsApp') ? 'WhatsApp ouvert' : 'e-mail envoyé' }}</small>@endif</div>
              @endif
            @endif
          </div>
          <div class="ce-act">
            @if ($e['etat'] === 'ecarte')
              <button class="btn btn-primary btn-sm" type="button" wire:click="reintegrer('{{ $s->id }}-{{ $f->id }}')" wire:loading.attr="disabled">Remettre dans le suivi</button>
            @elseif ($row['cert'])
              <a class="btn btn-ghost btn-sm" href="{{ route('pdf.certificat', $row['cert']) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>Voir le PDF</a>
            @elseif ($e['etat'] === 'transmis')
              <span class="small muted">{{ $row['request']->reference ?? 'Référence attribuée à la délivrance' }}</span>
            @elseif ($e['etat'] === 'eligible')
              <button class="btn btn-primary btn-sm" type="button" wire:click="ouvrir({{ $s->id }}, {{ $f->id }})" wire:loading.attr="disabled" wire:target="ouvrir,confirmer"><i class="fa-solid fa-award"></i>Transmettre au registre</button>
            @else
              <button class="btn btn-ghost btn-sm" type="button" wire:click="ouvrir({{ $s->id }}, {{ $f->id }})" wire:loading.attr="disabled" wire:target="ouvrir,confirmer" title="Transmettre le dossier et ses conditions manquantes au contrôle du registre">Décision du jury</button>
            @endif
            @if ($e['etat'] !== 'ecarte')<button class="btn btn-ghost btn-sm" type="button" wire:click="ouvrirBilan('{{ $s->id }}-{{ $f->id }}')" wire:loading.attr="disabled" wire:target="ouvrirBilan"><i class="fa-solid fa-image"></i>Image à envoyer</button>@endif
            @if (in_array($e['etat'], ['encours', 'eligible'], true))<button class="btn btn-quiet btn-sm" type="button" wire:click="ouvrirEcart('{{ $s->id }}-{{ $f->id }}')"><i class="fa-solid fa-user-slash"></i>Retirer de la liste</button>@endif
          </div>
        </article>
      @empty
        <x-panel><x-empty title="Aucun étudiant ici" :text="$etat || $q ? 'Changez de situation ou effacez la recherche.' : null" /></x-panel>
      @endforelse
    </div>
  @else
    @if ($lecture['erreur'])<div class="alert-strip as-warn mb-3" role="status"><span>Le registre officiel n’a pas pu être lu : {{ $lecture['erreur'] }} {{ $lecture['lu_le'] ? 'Voici la liste relevée le '.$lecture['lu_le']->translatedFormat('j F à H\hi').'.' : 'Seuls les certificats connus de MY EVC sont affichés.' }}</span></div>
    @else<p class="small muted mb-3">{{ $delivres->count() }} certificat{{ $delivres->count() > 1 ? 's' : '' }}, d’après le registre officiel, lu {{ $lecture['lu_le']->diffForHumans() }}.</p>@endif
    <div class="ce-delivres">
      @forelse ($delivres as $d)
        <article class="ce-deliv {{ $d['statut'] === 'revoque' ? 'revoque' : '' }}" wire:key="delivre-{{ $d['reference'] }}">
          <span class="et-photo"><x-avatar liste :src="$d['etudiant']?->photoUrl()" :name="$d['nom']" /><span class="rep {{ $d['statut'] === 'revoque' ? 'rep-ecarte' : 'rep-certifie' }}"><i class="fa-solid {{ $d['statut'] === 'revoque' ? 'fa-ban' : 'fa-award' }}" aria-hidden="true"></i></span></span>
          <div class="min-w-0"><h3>@if ($d['etudiant'])<a class="link-plain" href="{{ route('admin.etudiant', $d['etudiant']) }}" wire:navigate>{{ $d['nom'] }}</a>@else{{ $d['nom'] }}@endif</h3>
            <div class="small">{{ $d['formation'] }}</div>
            <div class="tag-elig"><x-pill :tone="$d['statut'] === 'revoque' ? 'bad' : ($d['registre'] ? 'ok' : 'mute')" :nodot="true" class="tag-test"><i class="fa-solid {{ $d['statut'] === 'revoque' ? 'fa-ban' : 'fa-award' }}"></i>{{ $d['statut'] === 'revoque' ? 'Certificat révoqué' : ($d['registre'] ? 'Certificat délivré' : 'Absent du registre') }}</x-pill></div>
            <p class="small muted mb-2"><span class="mono">{{ $d['reference'] }}</span><br>{{ $d['delivre_le'] ? 'Délivré le '.\Illuminate\Support\Carbon::parse($d['delivre_le'])->translatedFormat('j F Y') : 'Date non renseignée' }}@if ($d['mention']), mention {{ $d['mention'] }}@endif @if (! $d['etudiant'])<br>Pas de compte MY EVC à ce nom @endif</p>
            <div class="d-flex flex-wrap gap-2">
              @if ($d['url'])<a class="btn btn-ghost btn-sm" href="{{ $d['url'] }}" target="_blank" rel="noopener"><i class="fa-solid fa-shield-halved"></i>Voir au registre</a>@endif
              @if ($d['local'] && $d['statut'] !== 'revoque' && (! $d['local']->registryRequest || $d['local']->registryRequest->status === 'publie'))<a class="btn btn-quiet btn-sm" href="{{ route('pdf.certificat', $d['local']) }}" target="_blank" rel="noopener"><i class="fa-solid fa-file-pdf"></i>PDF</a>@endif
            </div></div>
        </article>
      @empty
        <x-panel><x-empty title="Aucun certificat délivré" :text="$q || $formation || $annee ? 'Effacez la recherche ou les filtres.' : null" /></x-panel>
      @endforelse
    </div>
  @endif
  <p class="small muted mt-4 mb-0">Les certificats sont délivrés et publiés par le registre officiel. MY EVC transmet les dossiers et récupère les PDF publiés sans les recréer.</p>
  @if ($cibleEcart)
    <x-modal title="Retirer du suivi du certificat" icon="fa-user-slash" wire:key="ecart-{{ $ecarter }}">
      <p><b>{{ $cibleEcart[0]->user->name }}</b> ne figurera plus dans le suivi du certificat {{ $cibleEcart[1]->name }}, et ses conditions ne seront plus affichées, ici comme dans son espace. Ses projets, ses paiements et son compte ne changent pas.</p>
      <p class="small muted">Vous pourrez le remettre dans le suivi à tout moment, depuis « Voir les étudiants retirés ».</p>
      <label class="form-label" for="motif-ecart">Motif <span class="muted">(facultatif, visible seulement par l’équipe)</span></label>
      <input class="form-control @error('motif') is-invalid @enderror" id="motif-ecart" wire:model="motif" maxlength="250" placeholder="Ex. : a changé de formation">@error('motif')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-primary" wire:click="confirmerEcart" wire:loading.attr="disabled" wire:target="confirmerEcart">Retirer de la liste</button></x-slot:footer>
    </x-modal>
  @endif
  @if ($donnees)
    <x-modal title="Image d’éligibilité" icon="fa-image" size="modal-lg" wire:key="bilan-{{ $bilan }}">
      <div class="ret" wire:ignore x-data="evcEligImage(@js($donnees))">
        <div class="ret-grid">
          <div class="ret-view" :aria-busy="busy"><template x-if="url"><img :src="url" alt="Éligibilité au certificat de {{ $donnees['nom'] }}"></template></div>
          <div class="ret-side">
            <div><label class="form-label" for="bilan-message">Message en bas de l’image</label><textarea id="bilan-message" class="form-control" rows="3" maxlength="110" x-model="message" @input.debounce.400ms="draw()"></textarea></div>
            <button type="button" class="btn btn-wa" @click="whatsapp()" :disabled="busy"><i class="fa-brands fa-whatsapp"></i>Envoyer par WhatsApp</button>
            <button type="button" class="btn btn-ghost" @click="mail()" :disabled="busy || envoi"><i class="fa-solid fa-envelope"></i><span x-text="envoi ? 'Envoi en cours…' : 'Envoyer par e-mail'"></span></button>
            <button type="button" class="btn btn-ghost" @click="download()" :disabled="busy"><i class="fa-solid fa-download"></i>Télécharger l’image</button>
            <p class="small muted mb-0">L’e-mail part à {{ $donnees['email'] }}, avec l’image jointe.</p>
            <p class="small mb-0" role="status" x-text="info"></p>
          </div>
        </div>
      </div>
      @error('imageBilan')<div class="small text-danger mt-2" role="alert">{{ $message }}</div>@enderror
    </x-modal>
  @endif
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
