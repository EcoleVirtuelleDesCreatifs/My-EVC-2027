<div>
  @if ($fs->isEmpty())
    <x-empty title="RECO 60 fermé" text="Il s'ouvrira dès que l'administration vous aura attribué une entreprise." />
  @else
    @if ($fs->count() > 1)
      <div class="seg seg-soft mb-3">@foreach ($fs as $fo)<button type="button" class="{{ $f->id === $fo->id ? 'on' : '' }}" wire:click="$set('code', '{{ $fo->code }}')"><span class="sw" style="background:var(--{{ strtolower($fo->code) }})"></span>RECO 60 {{ $fo->code }}</button>@endforeach</div>
    @endif

    @if ($p)
      @php($actif = $p->status === 'en_cours')
      @php($co = $p->company)
      @php($ouvertes = $p->tasks->whereIn('status', ['a_faire', 'en_cours'])->count())
      @php($vues = ['taches' => ['Tâches', $ouvertes], 'journal' => ['Journal', 0], 'entreprise' => [$co ? 'Entreprise' : 'Projet', 0], 'rapport' => ['Rapport', 0]])
      @php($defaut = $actif ? 'taches' : 'rapport')
      <div x-data="{ vue: @js($defaut), ouvrir(v) { this.vue = v; history.replaceState(history.state, '', '#' + v) } }" x-init="if (@js(array_keys($vues)).includes(location.hash.slice(1))) vue = location.hash.slice(1)" wire:key="reco-{{ $p->id }}">
        @include('livewire.etudiant._reco-tete')
        <div class="rk-tabs" role="tablist" aria-label="Rubriques de la RECO 60"
             @keydown.arrow-right.prevent="($event.target.nextElementSibling ?? $el.firstElementChild).focus(); document.activeElement.click()" @keydown.arrow-left.prevent="($event.target.previousElementSibling ?? $el.lastElementChild).focus(); document.activeElement.click()">
          @foreach ($vues as $v => [$nom, $n])<button type="button" role="tab" id="onglet-{{ $v }}" aria-controls="vue-{{ $v }}" aria-selected="{{ $v === $defaut ? 'true' : 'false' }}" :aria-selected="vue === '{{ $v }}'" :tabindex="vue === '{{ $v }}' ? 0 : -1" @click="ouvrir('{{ $v }}')">{{ $nom }}@if ($n) <span class="rk-n">{{ $n }}<span class="visually-hidden"> à rendre</span></span>@endif</button>@endforeach
        </div>
        @foreach (array_keys($vues) as $v)
          <div role="tabpanel" id="vue-{{ $v }}" aria-labelledby="onglet-{{ $v }}" x-show="vue === '{{ $v }}'" @if ($v !== $defaut) x-cloak @endif>@include('livewire.etudiant._reco-'.$v)</div>
        @endforeach
      </div>

      @if ($journal)
        <x-modal title="Nouvelle activité" icon="fa-plus">
          <div class="row g-3">
            <div class="col-sm-6"><label class="form-label">Date</label><input type="date" class="form-control @error('e.entry_date') is-invalid @enderror" wire:model="e.entry_date">@error('e.entry_date')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-sm-6"><label class="form-label">Temps passé (h)</label><input type="number" step="0.5" min="0" max="24" class="form-control @error('e.hours') is-invalid @enderror" wire:model="e.hours">@error('e.hours')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><label class="form-label">Action menée</label><input class="form-control @error('e.action') is-invalid @enderror" wire:model="e.action" placeholder="Ex. : Campagne Meta Ads 10 000 FCFA">@error('e.action')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><span class="form-label d-block">Résultats</span><x-texte-editor field="e.result" label="Résultats" :max="2000" placeholder="Ex. : 260 clics, CPC 38 FCFA" wire:key="tx-journal" /></div>
            <div class="col-12"><label class="form-label">Lien <span class="small muted">(facultatif)</span></label><input class="form-control @error('e.link') is-invalid @enderror" wire:model="e.link" placeholder="https://">@error('e.link')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="col-12"><label class="form-label">Preuve <span class="small muted">(capture, fichier — facultatif)</span></label><input type="file" class="form-control @error('preuve') is-invalid @enderror" wire:model="preuve">@error('preuve')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="small muted mt-1" wire:loading wire:target="preuve" role="status">Envoi du fichier…</div></div>
          </div>
          <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="ajouterEntree" wire:loading.attr="disabled" wire:target="ajouterEntree,preuve">Ajouter</button></x-slot:footer>
        </x-modal>
      @endif
      @if ($tache)
        <x-modal title="Rendre mon travail" icon="fa-paper-plane">
          <p class="fw-bold">{{ $p->tasks->firstWhere('id', $tache)?->title }}</p>
          <span class="form-label d-block">Ce que j'ai fait</span><x-texte-editor field="t.note" label="Ce que j’ai fait" placeholder="Décrivez votre travail et ses résultats…" wire:key="tx-rendu-{{ $tache }}" />
          <label class="form-label mt-3" for="rt-l">Lien <span class="small muted">(facultatif)</span></label><input id="rt-l" class="form-control @error('t.link') is-invalid @enderror" wire:model="t.link" placeholder="https://">@error('t.link')<div class="invalid-feedback">{{ $message }}</div>@enderror
          <label class="form-label mt-3" for="rt-p">Preuve <span class="small muted">(capture ou fichier, 20 Mo maximum)</span></label><input id="rt-p" type="file" class="form-control @error('preuve') is-invalid @enderror" wire:model="preuve">@error('preuve')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="small muted mt-1" wire:loading wire:target="preuve" role="status">Envoi du fichier…</div>
          <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="rendreTache" wire:loading.attr="disabled" wire:target="rendreTache,preuve">Envoyer</button></x-slot:footer>
        </x-modal>
      @endif
      @if ($editKpi)
        <x-modal title="Mes indicateurs" icon="fa-chart-line">
          @foreach ($kpis as $i => $k)
            <div class="row g-2 mb-2"><div class="col-7"><input class="form-control @error('kpis.'.$i.'.l') is-invalid @enderror" placeholder="Indicateur (ex. : Abonnés)" wire:model="kpis.{{ $i }}.l"></div><div class="col-4"><input class="form-control @error('kpis.'.$i.'.v') is-invalid @enderror" placeholder="Valeur" wire:model="kpis.{{ $i }}.v"></div>
              <div class="col-1"><button type="button" class="btn btn-quiet btn-icon" wire:click="$set('kpis', {{ json_encode(array_values(array_diff_key($kpis, [$i => 1]))) }})" aria-label="Retirer"><i class="fa-solid fa-xmark"></i></button></div></div>
          @endforeach
          <button type="button" class="btn btn-ghost btn-sm" wire:click="ajouterKpi"><i class="fa-solid fa-plus"></i>Ajouter un indicateur</button>
          <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrerKpi">Enregistrer</button></x-slot:footer>
        </x-modal>
      @endif
    @endif
  @endif
</div>
