<div class="rj" x-data="{
    cles: @js(array_keys($sources)), noms: @js(array_map(fn ($s) => $s[0], $sources)), encours: null, fait: 0, trouve: null,
    async lancer() {
      if (this.encours) return; let n = 0; this.trouve = null; this.fait = 0;
      for (const c of this.cles) { this.encours = c; try { n += (await $wire.scanner(c)).utiles } catch (e) {} this.fait++ }
      this.encours = null; this.trouve = n; $wire.$refresh();
    } }">
  <section class="rj-tete" :class="encours && 'actif'">
    <div class="rj-ecran" aria-hidden="true"><i></i>@foreach ($leads->take(5) as $l)<b style="--a:{{ ($l->id * 73) % 360 }}deg;--r:{{ 28 + ($l->id * 31) % 66 }}"></b>@endforeach</div>
    <div class="rj-intro">
      <h2>{{ $compteurs['trier'] ? $compteurs['trier'].' offre'.($compteurs['trier'] > 1 ? 's' : '').' à trier' : 'Rien à trier pour le moment' }}</h2>
      <p>Le radar relit {{ count($sources) }} sites d’emploi dans le monde et garde les offres de vos métiers : {{ mb_strtolower(implode(', ', $formations)) }}. {{ $aujourdhui }} annonce{{ $aujourdhui > 1 ? 's' : '' }} repérée{{ $aujourdhui > 1 ? 's' : '' }} aujourd’hui.</p>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn btn-primary" @click="lancer" :disabled="encours"><i class="fa-solid fa-satellite-dish" :class="encours && 'fa-beat-fade'"></i><span x-text="encours ? 'Lecture de ' + noms[encours] + ' (' + (fait + 1) + ' sur ' + cles.length + ')' : 'Chercher maintenant'">Chercher maintenant</span></button>
        <button type="button" class="btn btn-ghost" wire:click="$set('coller', true)"><i class="fa-solid fa-paste"></i>Coller une annonce</button>
        <button type="button" class="btn btn-ghost" wire:click="$parent.$set('vue', 'reglages')"><i class="fa-solid fa-sliders"></i>Réglages</button>
      </div>
      <p class="rj-etat" role="status"><span x-show="trouve !== null" x-cloak x-text="trouve ? trouve + ' nouvelle(s) offre(s) utile(s).' : 'Aucune nouvelle offre utile depuis le dernier passage.'"></span><span x-show="trouve === null">{{ $dernier ? 'Dernier passage '.$dernier->diffForHumans().'.' : 'Le radar n’est pas encore passé.' }}</span></p>
    </div>
  </section>

  @php($zones = \App\Services\Radar\Lecteur::ZONES) @php($pannes = $etats->filter(fn ($e) => $e->active && in_array($e->etat, ['erreur', 'refus'], true))->count())
  <details class="rj-pli" wire:ignore.self>
    <summary><span><b>{{ count($sources) }} sites lus automatiquement</b><small>{{ $etats->where('etat', 'ok')->count() }} répondent{{ $pannes ? ', '.$pannes.' à revoir' : '' }}. Côte d’Ivoire toutes les {{ $reglages['minutes_ci'] }} minutes, le reste du monde toutes les {{ $reglages['heures_monde'] }} heure{{ $reglages['heures_monde'] > 1 ? 's' : '' }}.</small></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
    @foreach ($zones as $z => $titre)
      <h3>{{ $titre }}</h3>
      <div class="rj-sources">
        @foreach (array_filter($sources, fn ($x) => $x[5] === $z) as $k => [$nom, $pays])
          @php($e = $etats->get($k)) @php($actif = $e?->active ?? true) @php($etat = ! $actif ? 'off' : ($e?->etat ?? 'attente'))
          <div class="rj-src {{ $etat }}" :class="encours === '{{ $k }}' && 'lit'">
            <div><b>{{ $nom }}</b><small>{{ ! $actif ? 'Désactivé' : ($e?->message ?: ($e?->passage_at ? $e->lues.' annonces lues '.$e->passage_at->diffForHumans() : 'Pas encore lu')) }}</small></div>
            <label class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" role="switch" @checked($actif) wire:click="basculerSource('{{ $k }}')" aria-label="Suivre {{ $nom }}"></label>
          </div>
        @endforeach
      </div>
    @endforeach
  </details>
  <details class="rj-pli" wire:ignore.self>
    <summary><span><b>{{ array_sum(array_map('count', $annuaire)) }} autres sites à ouvrir en un clic</b><small>LinkedIn, Indeed, Upwork, Facebook… ne se laissent pas lire automatiquement. Ouvrez la recherche, puis utilisez « Coller une annonce » : le radar l’analyse comme les autres.</small></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
    <div class="seg seg-soft mt-3 flex-wrap">@foreach ($formations as $c => $n)<button type="button" class="{{ ($metier ?: 'DG') === $c ? 'on' : '' }}" wire:click="$set('metier','{{ $c }}')">{{ $n }}</button>@endforeach</div>
    @foreach ($annuaire as $titre => $sites)
      <h3>{{ $titre }}</h3>
      <div class="rj-liens">@foreach ($sites as $n => $u)<a href="{{ $u }}" target="_blank" rel="noopener nofollow">{{ $n }}</a>@endforeach</div>
    @endforeach
  </details>

  <div class="seg seg-soft mb-3 flex-wrap">
    @foreach (\App\Livewire\Admin\RadarJob::ONGLETS as $k => $l)<button type="button" class="{{ $onglet === $k ? 'on' : '' }}" wire:click="$set('onglet','{{ $k }}')">{{ $l }} <span class="cnt">{{ $compteurs[$k] ?? 0 }}</span></button>@endforeach
  </div>
  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0" style="min-width:220px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Poste, entreprise, ville…" wire:model.live.debounce.300ms="recherche" aria-label="Rechercher une annonce"></label>
    <select class="form-select" wire:model.live="metier" aria-label="Métier"><option value="">Tous les métiers</option>@foreach ($formations as $c => $n)<option value="{{ $c }}">{{ $n }}</option>@endforeach</select>
    <select class="form-select" wire:model.live="zone" aria-label="Zone"><option value="">Toutes les zones</option>@foreach ($zones as $z => $n)<option value="{{ $z }}">{{ $n }}</option>@endforeach</select>
    <select class="form-select" wire:model.live="source" aria-label="Site"><option value="">Tous les sites</option>@foreach ($sources as $k => [$n])<option value="{{ $k }}">{{ $n }}</option>@endforeach<option value="linkedin">LinkedIn</option><option value="facebook">Facebook</option><option value="manuel">Ajout manuel</option></select>
  </div>

  <div class="rj-liste" wire:loading.class="wire-loading" wire:target="onglet,metier,zone,source,recherche">
    @forelse ($leads as $l)
      <article class="rj-offre {{ $ouvert === $l->id ? 'ouverte' : '' }}" wire:key="lead-{{ $l->id }}">
        <div class="rj-note {{ $l->ton() }}" style="--n:{{ $l->score }}" title="Correspondance avec les métiers de l’EVC"><b>{{ $l->score }}</b></div>
        <div class="rj-corps">
          <h3><button type="button" wire:click="ouvrir({{ $l->id }})" aria-expanded="{{ $ouvert === $l->id ? 'true' : 'false' }}">{{ $l->title }}</button></h3>
          <p class="rj-qui">{{ implode(', ', array_filter([$l->company, $l->location])) ?: 'Entreprise non précisée' }}</p>
          <div class="rj-tags">@foreach ($l->formations ?? [] as $c)@if (isset(\App\Services\Radar\Analyste::FAMILLES[$c]))<x-fchip :code="$c" />@elseif (isset($formations[$c]))<span>{{ $formations[$c] }}</span>@endif @endforeach @if ($l->contract_type)<span>{{ $l->contract_type }}</span>@endif @if ($l->remote)<span>Télétravail</span>@endif @if ($l->salary)<span>{{ $l->salary }}</span>@endif</div>
          <p class="rj-quand">{{ $l->sourceNom() }}, repérée {{ $l->created_at->diffForHumans() }}@if ($l->expires_on), <b>limite le {{ $l->expires_on->translatedFormat('j M Y') }}</b>@endif</p>
          @if ($l->alerte)<p class="rj-alerte"><i class="fa-solid fa-triangle-exclamation"></i>{{ $l->alerte }}</p>@endif
        </div>
        <div class="rj-actions">
          @if ($l->status === 'transferee')
            <button type="button" class="btn btn-ghost btn-sm" wire:click="transferer({{ $l->id }})">{{ $l->job_offer_id ? 'Ouvrir l’offre' : 'Transférer à nouveau' }}</button>
          @else
            <button type="button" class="btn btn-primary btn-sm" wire:click="transferer({{ $l->id }})"><i class="fa-solid fa-share"></i>Transférer</button>
            @if ($l->status !== 'gardee')<button type="button" class="btn btn-ghost btn-sm" wire:click="classer({{ $l->id }}, 'gardee')">Garder</button>@endif
            @if ($l->status !== 'ecartee')<button type="button" class="btn btn-quiet btn-sm" wire:click="classer({{ $l->id }}, 'ecartee')">Écarter</button>@else<button type="button" class="btn btn-quiet btn-sm" wire:click="classer({{ $l->id }}, 'nouvelle')">Remettre à trier</button>@endif
          @endif
        </div>
        @if ($ouvert === $l->id)
          <div class="rj-detail">
            <div><h4>Pourquoi cette note</h4><ul>@foreach ($l->raisons ?? [] as $r)<li>{{ $r }}</li>@endforeach</ul>
              @if ($l->url)<a class="btn btn-ghost btn-sm" href="{{ $l->url }}" target="_blank" rel="noopener nofollow">Lire l’annonce d’origine</a>@endif</div>
            <div class="rich-text">{!! $l->description ? \App\Services\Radar\Analyste::miseEnPage($l->description) : '<p>Le détail n’a pas été relevé. Ouvrez l’annonce d’origine pour la lire.</p>' !!}</div>
          </div>
        @endif
      </article>
    @empty
      <x-panel><x-empty :title="$onglet === 'trier' ? 'Aucune offre à trier' : 'Aucune annonce ici'" :text="$onglet === 'trier' ? 'Lancez « Chercher maintenant » ou revenez plus tard : vous serez prévenu dans la cloche.' : null" /></x-panel>
    @endforelse
  </div>
  <div class="mt-3">{{ $leads->links() }}</div>

  @if ($coller)
    <x-modal title="Coller une annonce" icon="fa-paste">
      <p class="small">Copiez le texte vu sur LinkedIn, Facebook, WhatsApp ou ailleurs. Le radar retrouve le poste, le lieu et la date limite, puis note l’offre.</p>
      <label class="form-label" for="rj-texte">Texte de l’annonce *</label><textarea id="rj-texte" class="form-control mb-2" rows="9" wire:model="collerTexte"></textarea>@error('collerTexte')<div class="small text-danger mb-2">{{ $message }}</div>@enderror
      <label class="form-label" for="rj-lien">Lien de l’annonce</label><input id="rj-lien" class="form-control mb-2" wire:model="collerUrl" placeholder="https://…">@error('collerUrl')<div class="small text-danger mb-2">{{ $message }}</div>@enderror
      <label class="form-label" for="rj-titre">Intitulé du poste, si le radar risque de se tromper</label><input id="rj-titre" class="form-control" wire:model="collerTitre">
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="ajouter" wire:loading.attr="disabled">Analyser l’annonce</button></x-slot:footer>
    </x-modal>
  @endif
</div>
