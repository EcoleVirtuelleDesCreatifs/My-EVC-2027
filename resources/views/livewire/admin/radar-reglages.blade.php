<div class="rr">
  <x-panel title="Métiers recherchés" sub="Le radar garde une annonce quand son titre contient un de ces métiers.">
    <x-slot:tools><button type="button" class="btn btn-primary btn-sm" wire:click="ouvrirMetier('')"><i class="fa-solid fa-plus"></i>Ajouter un métier</button></x-slot:tools>
    <div class="rr-metiers">
      @foreach ($metiers as $k => $x)
        <article class="rr-metier {{ $x['actif'] ? '' : 'off' }}" wire:key="metier-{{ $k }}">
          <div class="rr-h"><h3>{{ $x['nom'] }}</h3><label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" @checked($x['actif']) wire:click="basculerMetier('{{ $k }}')" aria-label="Rechercher {{ $x['nom'] }}"></label></div>
          <p class="small muted mb-2">{{ $x['base'] ? 'Reconnaît : '.$exemples[$k].'…' : implode(', ', array_slice($x['mots'], 0, 8)).(count($x['mots']) > 8 ? '…' : '') }}</p>
          @if ($x['base'] && $x['mots'])<p class="small mb-2"><b>Ajoutés par vous :</b> {{ implode(', ', $x['mots']) }}</p>@endif
          <div class="d-flex flex-wrap gap-2"><button type="button" class="btn btn-ghost btn-sm" wire:click="ouvrirMetier('{{ $k }}')">{{ $x['base'] ? 'Ajouter des mots' : 'Modifier' }}</button>
            @unless ($x['base'])<button type="button" class="btn btn-quiet btn-sm" wire:click="supprimerMetier('{{ $k }}')" wire:confirm="Supprimer le métier « {{ $x['nom'] }} » ? Ses annonces non triées disparaîtront de la liste.">Supprimer</button>@endunless</div>
        </article>
      @endforeach
    </div>
  </x-panel>

  <x-panel title="Sites d’emploi" class="mt-4" :sub="count($sources).' sites lus automatiquement'">
    <x-slot:tools><button type="button" class="btn btn-primary btn-sm" wire:click="$set('site', true)"><i class="fa-solid fa-plus"></i>Ajouter un site</button></x-slot:tools>
    @if ($sites)
      <h3 class="rr-st">Ajoutés par vous</h3>
      @foreach ($sites as $k => $x)
        @php($e = $etats->get($k))
        <div class="row-item px-0" wire:key="{{ $k }}"><div class="ri-main"><div class="ri-t">{{ $x['nom'] }} <x-pill :tone="$x['type'] === 'lien' ? 'mute' : ($e && in_array($e->etat, ['erreur', 'refus']) ? 'warn' : 'ok')">{{ $x['type'] === 'lien' ? 'À ouvrir en un clic' : 'Lu automatiquement' }}</x-pill></div>
          <div class="ri-s"><a class="link-evc" href="{{ $x['url'] }}" target="_blank" rel="noopener nofollow">{{ \Illuminate\Support\Str::limit(preg_replace('#^https://(www\.)?#', '', $x['url']), 60) }}</a>, {{ $zones[$x['zone']] }}@if ($e?->message). {{ $e->message }}@elseif ($e?->passage_at). {{ $e->lues }} annonces lues {{ $e->passage_at->diffForHumans() }}@endif</div></div>
          @if ($x['type'] !== 'lien')<label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" @checked($e?->active ?? true) wire:click="basculerSite('{{ $k }}')" aria-label="Suivre {{ $x['nom'] }}"></label>@endif
          <button type="button" class="btn btn-quiet btn-sm" wire:click="retirerSite('{{ $k }}')" wire:confirm="Retirer « {{ $x['nom'] }} » du radar ?">Retirer</button></div>
      @endforeach
    @endif
    <details class="rj-pli mt-3 mb-0" wire:ignore.self><summary><span><b>Sites fournis avec le radar</b><small>Coupez ceux qui ne vous intéressent pas.</small></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
      @foreach ($zones as $z => $titre)
        <h3>{{ $titre }}</h3>
        <div class="rj-sources">@foreach (array_filter(\App\Services\Radar\Lecteur::SOURCES, fn ($x) => $x[5] === $z) as $k => [$nom])
          <div class="rj-src {{ ($etats->get($k)?->active ?? true) ? ($etats->get($k)?->etat ?? 'attente') : 'off' }}" wire:key="src-{{ $k }}"><b>{{ $nom }}</b><label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" @checked($etats->get($k)?->active ?? true) wire:click="basculerSite('{{ $k }}')" aria-label="Suivre {{ $nom }}"></label></div>
        @endforeach</div>
      @endforeach
    </details>
  </x-panel>

  <x-panel title="Règles de tri" class="mt-4">
    <form wire:submit="enregistrerRegles" class="d-flex flex-column gap-4">
      <fieldset><legend>Zones suivies</legend><div class="rr-choix">@foreach ($zones as $k => $l)<label><input class="form-check-input" type="checkbox" value="{{ $k }}" wire:model="g.zones">{{ $l }}</label>@endforeach</div>@error('g.zones')<div class="small text-danger" role="alert">{{ $message }}</div>@enderror</fieldset>
      <fieldset><legend>Types de contrat</legend><div class="rr-choix">@foreach ($contrats as $c)<label><input class="form-check-input" type="checkbox" value="{{ $c }}" wire:model="g.contrats">{{ $c }}</label>@endforeach</div><p class="small muted mt-2 mb-0">Sans choix, tous les contrats sont gardés. Une annonce qui ne précise pas son contrat est toujours gardée.</p></fieldset>
      <div><label class="form-label" for="rr-ex">Mots à écarter</label><textarea class="form-control" id="rr-ex" rows="3" wire:model="g.exclus" placeholder="bénévole&#10;commission"></textarea><p class="small muted mt-1 mb-0">Un mot par ligne. Une annonce dont le titre contient un de ces mots n’est pas affichée.</p></div>
      <div class="row g-3">
        <div class="col-md-4"><label class="form-label" for="rr-n">Note minimale pour « À trier »</label><input class="form-control @error('g.note_min') is-invalid @enderror" id="rr-n" type="number" min="20" max="95" wire:model="g.note_min">@error('g.note_min')<div class="invalid-feedback">{{ $message }}</div>@enderror<p class="small muted mt-1 mb-0">Plus haute : moins d’offres, mais plus proches.</p></div>
        <div class="col-md-4"><label class="form-label" for="rr-ci">Côte d’Ivoire : relire toutes les</label><select class="form-select" id="rr-ci" wire:model="g.minutes_ci">@foreach ([15 => '15 minutes', 30 => '30 minutes', 60 => 'heures', 120 => '2 heures', 360 => '6 heures'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-4"><label class="form-label" for="rr-mo">Reste du monde : relire toutes les</label><select class="form-select" id="rr-mo" wire:model="g.heures_monde">@foreach ([1 => 'heures', 2 => '2 heures', 4 => '4 heures', 6 => '6 heures', 12 => '12 heures', 24 => '24 heures'] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></div>
      </div>
      <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" wire:model="g.alertes"><span class="form-check-label">Prévenir l’équipe des nouvelles offres (une notification toutes les 3 heures au plus)</span></label>
      <div><button class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="enregistrerRegles">Enregistrer les règles</button></div>
    </form>
  </x-panel>

  @if ($metier !== null)
    @php($base = $metier !== '' && $metiers[$metier]['base'])
    <x-modal :title="$metier === '' ? 'Ajouter un métier' : ($base ? $metiers[$metier]['nom'] : 'Modifier le métier')" icon="fa-briefcase">
      @unless ($base)<div class="mb-3"><label class="form-label" for="mm-n">Nom du métier</label><input class="form-control @error('m.nom') is-invalid @enderror" id="mm-n" wire:model="m.nom" placeholder="Ex. : Montage vidéo">@error('m.nom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>@endunless
      <div class="mb-3"><label class="form-label" for="mm-m">{{ $base ? 'Autres intitulés à reconnaître' : 'Intitulés de poste à chercher' }}</label><textarea class="form-control @error('m.mots') is-invalid @enderror" id="mm-m" rows="5" wire:model="m.mots" placeholder="monteur vidéo&#10;video editor&#10;vidéaste"></textarea>@error('m.mots')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <p class="small muted mt-1 mb-0">Un par ligne, en français et en anglais. Les accents, le féminin et le pluriel sont reconnus.</p></div>
      <div class="mb-3"><label class="form-label" for="mm-c">Compétences ou logiciels <span class="muted">(facultatif)</span></label><textarea class="form-control" id="mm-c" rows="3" wire:model="m.competences" placeholder="Premiere Pro&#10;After Effects"></textarea><p class="small muted mt-1 mb-0">Citées dans l’annonce, elles augmentent sa note.</p></div>
      @unless ($base)<div><label class="form-label" for="mm-f">Étudiants concernés</label><select class="form-select" id="mm-f" wire:model="m.formation"><option value="">Aucune formation en particulier</option>@foreach ($formations as $c => $n)<option value="{{ $c }}">{{ $n }}</option>@endforeach</select><p class="small muted mt-1 mb-0">Ces étudiants vous seront proposés au moment du transfert.</p></div>@endunless
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-primary" wire:click="enregistrerMetier" wire:loading.attr="disabled" wire:target="enregistrerMetier">Enregistrer</button></x-slot:footer>
    </x-modal>
  @endif

  @if ($site)
    <x-modal title="Ajouter un site d’emploi" icon="fa-globe">
      <div class="mb-3"><label class="form-label" for="ss-n">Nom du site</label><input class="form-control @error('s.nom') is-invalid @enderror" id="ss-n" wire:model="s.nom" placeholder="Ex. : Yop Emploi">@error('s.nom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      <div class="mb-3"><label class="form-label" for="ss-u">Adresse de la page des offres</label><input class="form-control @error('s.url') is-invalid @enderror" id="ss-u" inputmode="url" wire:model.blur="s.url" placeholder="https://www.exemple.ci/offres-emploi">@error('s.url')<div class="invalid-feedback">{{ $message }}</div>@enderror<p class="small muted mt-1 mb-0">La page qui liste les annonces, pas l’accueil du site.</p></div>
      <div class="mb-3"><label class="form-label" for="ss-z">Zone</label><select class="form-select" id="ss-z" wire:model.live="s.zone">@foreach ($zones as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
      @if ($essai)
        <div class="rr-essai {{ $essai['type'] === 'lien' ? 'non' : 'oui' }}" role="status"><b>{{ $essai['message'] }}</b>
          @if ($essai['type'] === 'lien')<p class="mb-0">Vous pouvez quand même l’ajouter à la liste « à ouvrir en un clic ».</p>
          @else<p class="mb-1">{{ $essai['lues'] }} titres lus, dont {{ $essai['utiles'] }} pour vos métiers. {{ $essai['utiles'] ? 'Exemples retenus :' : 'Exemples lus :' }}</p><ul class="mb-0">@foreach ($essai['exemples'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif</div>
      @endif
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button>
        @if (! $essai)<button type="button" class="btn btn-primary" wire:click="essayerSite" wire:loading.attr="disabled" wire:target="essayerSite"><span wire:loading.remove wire:target="essayerSite">Essayer ce site</span><span wire:loading wire:target="essayerSite">Lecture en cours…</span></button>
        @elseif ($essai['type'] === 'lien')<button type="button" class="btn btn-primary" wire:click="ajouterSite(true)" wire:loading.attr="disabled" wire:target="ajouterSite">Ajouter à la liste</button>
        @else<button type="button" class="btn btn-quiet" wire:click="ajouterSite(true)" wire:loading.attr="disabled" wire:target="ajouterSite">Seulement un lien</button><button type="button" class="btn btn-primary" wire:click="ajouterSite" wire:loading.attr="disabled" wire:target="ajouterSite">Ajouter au radar</button>@endif</x-slot:footer>
    </x-modal>
  @endif
</div>
