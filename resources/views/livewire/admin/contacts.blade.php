<div>
  <div class="d-flex flex-wrap gap-2 d-sm-none mb-3"><button class="btn btn-primary" wire:click="rediger"><i class="fa-solid fa-paper-plane"></i>Écrire à un groupe</button><button class="btn btn-ghost" wire:click="$set('import', true)"><i class="fa-solid fa-file-import"></i>Importer</button></div>
  <div class="ct-groupes" role="group" aria-label="Groupes de contacts">
    @foreach (\App\Support\Publics::LISTE as $k => [$l, $aide])
      @continue($k === 'import' && ! $nb[$k] && $g !== $k)
      <button type="button" class="{{ $g === $k ? 'on' : '' }}" wire:click="$set('groupe', '{{ $k }}')" aria-pressed="{{ $g === $k ? 'true' : 'false' }}"><strong>{{ $nb[$k] }}</strong><span>{{ $l }}</span><small>{{ $aide }}</small></button>
    @endforeach
  </div>

  @if ($campagnes->isNotEmpty())
    <x-panel title="Envois récents" class="mb-3" :p0="true">
      @foreach ($campagnes as $x)@php($b = $x->bilan())
        <div class="row-item" wire:key="camp-{{ $x->id }}"><span class="icon-sq"><i class="fa-solid {{ $x->news_id ? 'fa-newspaper' : 'fa-paper-plane' }}"></i></span>
          <div class="ri-main"><div class="ri-t">{{ $x->sujet }}</div><div class="ri-s">{{ $x->created_at->translatedFormat('j M Y à H\hi') }}{{ $x->auteur ? ' par '.$x->auteur->name : '' }}, {{ $b['envoye'] }} envoyé{{ $b['envoye'] > 1 ? 's' : '' }} sur {{ $b['total'] }}{{ $b['echec'] ? ', '.$b['echec'].' en échec' : '' }}{{ $b['exclu'] ? ', '.$b['exclu'].' désabonné(s)' : '' }}</div></div>
          @if ($b['attente'])<x-pill :tone="$x->stopped_at ? 'mute' : 'info'">{{ $x->stopped_at ? 'Arrêté' : 'En cours' }}</x-pill><button class="btn btn-ghost btn-sm" wire:click="arreter({{ $x->id }})">{{ $x->stopped_at ? 'Reprendre' : 'Arrêter' }}</button>@else<x-pill tone="ok">Terminé</x-pill>@endif</div>
      @endforeach
    </x-panel>
  @endif

  <div class="filters-row mb-3">
    <label class="search-field flex-grow-1 mb-0"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom, e-mail, téléphone…" wire:model.live.debounce.300ms="q" aria-label="Rechercher un contact"></label>
    <button class="btn btn-ghost" wire:click="exporter"><i class="fa-solid fa-file-csv"></i>Exporter</button>
  </div>
  <x-panel :p0="true" wire:loading.class="wire-loading" wire:target="groupe,q">
    @forelse ($items as $x)@php($f = $fiches->get($x['email'])) @php($a = $abos->get($x['email']))
      <div class="row-item ct-ligne" wire:key="ct-{{ $g }}-{{ $x['email'] }}">
        <x-avatar :name="$x['name'] ?: $x['email']" :size="44" />
        <div class="ri-main"><div class="ri-t">{{ $x['name'] ?: $x['email'] }} @foreach ((array) $f?->formations as $code)<x-fchip :code="$code" /> @endforeach</div>
          <div class="ri-s">{{ collect([$x['name'] ? $x['email'] : null, $x['phone'], collect([$f?->city, $f?->country])->filter()->implode(', '), $f?->contacted_at ? 'depuis le '.$f->contacted_at->translatedFormat('j M Y') : null])->filter()->implode(' · ') }}</div>
          @if ($f?->note)<div class="ri-s ct-note">{{ \Illuminate\Support\Str::limit($f->note, 160) }}</div>@endif</div>
        @if ($a?->unsubscribed_at)<x-pill tone="mute">Désabonné</x-pill>@elseif ($a)<x-pill tone="ok">Reçoit les actualités</x-pill>@endif
        @if (! $a?->unsubscribed_at)<div class="d-flex gap-2">@if ($wa = $message($x))<a class="btn btn-wa btn-sm" href="{{ $wa }}" target="_blank" rel="noopener" wire:click="noterWhatsapp('{{ $x['email'] }}')"><i class="fa-brands fa-whatsapp"></i>WhatsApp</a>@endif
          <a class="btn btn-ghost btn-sm" href="mailto:{{ $x['email'] }}"><i class="fa-solid fa-envelope"></i>E-mail</a></div>@endif
      </div>
    @empty
      <div class="p-4"><x-empty :title="$q ? 'Aucun contact ne correspond' : 'Aucun contact dans ce groupe'" text="Importez un fichier pour ajouter des contacts." /></div>
    @endforelse
  </x-panel>
  <div class="mt-3">{{ $items->links() }}</div>

  @if ($import)
    <x-modal title="Importer des contacts" icon="fa-file-import">
      <p>Fichier <b>.csv</b> avec une colonne « email » (et si possible nom, téléphone, pays, ville, formation), ou fichier <b>.json</b> de l’ancienne plateforme.</p>
      <input type="file" class="form-control @error('fichier') is-invalid @enderror" wire:model="fichier" accept=".csv,.json,.txt" aria-label="Fichier de contacts">
      @error('fichier')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
      <p class="small muted mt-3 mb-0">Les contacts déjà présents ne sont pas créés deux fois. Aucun message ne part pendant l’import.</p>
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-primary" wire:click="importer" wire:loading.attr="disabled" wire:target="fichier,importer" @disabled(! $fichier)>Importer</button></x-slot:footer>
    </x-modal>
  @endif

  @if ($redaction)
    <x-modal title="Écrire à un groupe" icon="fa-paper-plane" size="modal-lg">
      <fieldset class="mb-3"><legend class="form-label fs-6">Destinataires</legend>
        @foreach (\App\Support\Publics::LISTE as $k => [$l, $aide])@continue(! $nb[$k])<label class="form-check"><input type="checkbox" class="form-check-input" value="{{ $k }}" wire:model.live="c.publics"><span class="form-check-label">{{ $l }} <span class="muted">({{ $nb[$k] }})</span></span></label>@endforeach
        @error('c.publics')<div class="small text-danger">{{ $message }}</div>@enderror
        <p class="mt-2 mb-0"><b>{{ $vises }} personne{{ $vises > 1 ? 's' : '' }}</b> <span class="muted">recevront l’e-mail. Chacune n’est comptée qu’une fois ; les désabonnés et les étudiants en cours de formation sont écartés.</span></p></fieldset>
      <div class="mb-3"><label class="form-label" for="ct-sujet">Objet</label><input id="ct-sujet" class="form-control @error('c.sujet') is-invalid @enderror" maxlength="150" wire:model="c.sujet">@error('c.sujet')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
      <div class="mb-3"><label class="form-label" for="ct-msg">Message</label><textarea id="ct-msg" rows="9" class="form-control @error('c.message') is-invalid @enderror" maxlength="3000" wire:model="c.message"></textarea><div class="form-text">{nom} est remplacé par le nom de la personne.</div>@error('c.message')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
      <div class="row g-3"><div class="col-md-5"><label class="form-label" for="ct-btn">Texte du bouton</label><input id="ct-btn" class="form-control @error('c.bouton') is-invalid @enderror" maxlength="40" wire:model="c.bouton">@error('c.bouton')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-7"><label class="form-label" for="ct-lien">Lien du bouton</label><input id="ct-lien" type="url" class="form-control @error('c.lien') is-invalid @enderror" wire:model="c.lien">@error('c.lien')<div class="invalid-feedback">{{ $message }}</div>@enderror</div></div>
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="essayer" wire:loading.attr="disabled">M’envoyer un essai</button><button type="button" class="btn btn-primary" wire:click="envoyer" wire:loading.attr="disabled" wire:confirm="Envoyer cet e-mail à {{ $vises }} personne(s) ?" @disabled(! $vises)><i class="fa-solid fa-paper-plane"></i>Envoyer à {{ $vises }} personne{{ $vises > 1 ? 's' : '' }}</button></x-slot:footer>
    </x-modal>
  @endif
</div>
