@php($n = fn ($v) => number_format($v, 0, ',', ' ')) @php($S = \App\Models\WhatsappModele::STATUTS) @php($gras = fn ($t) => preg_replace('/\*(\S(?:[^*\n]*\S)?)\*/u', '<strong>$1</strong>', e($t)))
<div>
  <div class="d-sm-none mb-3"><button class="btn btn-wa" wire:click="programmer"><i class="fa-solid fa-calendar-plus"></i>Programmer une diffusion</button></div>
  <nav class="wam-onglets" aria-label="WhatsApp">@foreach (\App\Livewire\Admin\WhatsappCentre::ONGLETS as $k => $l)<button type="button" wire:click="aller('{{ $k }}')" @if ($o === $k) aria-current="page" @endif>{{ $l }}@if ($k === 'conversations' && $nonLus)<b>{{ $nonLus }}</b>@endif</button>@endforeach</nav>

  @if (! $connecte && $o !== 'connexion')
    <div class="alert-strip as-warn mb-3"><i class="fa-solid fa-plug-circle-xmark"></i><span><b>Le numéro WhatsApp de l’EVC n’est pas encore connecté.</b> Vous pouvez préparer vos diffusions et vos modèles ; rien ne partira avant la connexion. <button type="button" class="ch-lien" wire:click="aller('connexion')">Voir la connexion</button></span></div>
  @endif

  @if ($o === 'diffusions')
    @if ($pause)<div class="alert-strip as-warn mb-3"><i class="fa-solid fa-pause"></i><span>{{ $pause }}</span></div>@endif
    <x-panel title="Diffusions programmées" :p0="true" wire:poll.30s.visible>
      @forelse ($diffusions as $x)@php($b = $x->bilan()) @php($s = $x->suivi())
        @php([$ton, $etat] = match (true) { ! $x->validee_le => ['warn', 'À valider'], (bool) $x->stopped_at => ['mute', 'Arrêtée'], ! $b['attente'] => ['ok', 'Terminée'], $x->programmee_le->isFuture() => ['info', 'Programmée'], default => ['info', 'En cours'] })
        <div class="row-item wam-diff" wire:key="df-{{ $x->id }}">
          <div class="ri-main"><div class="ri-t">{{ $x->sujet }} <x-pill :tone="$ton">{{ $etat }}</x-pill></div>
            <div class="ri-s">{{ ucfirst($x->programmee_le->translatedFormat('l j F Y à H\hi')) }}, {{ $n($b['total']) }} personne{{ $b['total'] > 1 ? 's' : '' }}, modèle « {{ $x->modele?->titre ?? 'supprimé' }} »</div>
            @if ($x->arret_motif)<div class="ri-s text-danger">{{ $x->arret_motif }}</div>@endif
            @if ($x->validee_le && $s['partis'] + $s['echecs'])<dl class="wam-suivi">@foreach (['partis' => 'envoyés', 'livres' => 'reçus', 'lus' => 'lus', 'reponses' => 'ont répondu', 'echecs' => 'non remis'] as $k => $l)<div @class(['zero' => ! $s[$k]])><dd>{{ $n($s[$k]) }}</dd><dt>{{ $l }}</dt></div>@endforeach @if ($b['attente'])<div><dd>{{ $n($b['attente']) }}</dd><dt>en attente</dt></div>@endif</dl>@endif</div>
          <div class="d-flex flex-wrap gap-2">@if (! $x->validee_le)<button class="btn btn-wa btn-sm" wire:click="demanderValidation({{ $x->id }})"><i class="fa-solid fa-check"></i>Valider l’envoi</button><button class="btn btn-ghost btn-sm" wire:click="supprimerDiffusion({{ $x->id }})" wire:confirm="Supprimer cette diffusion ? Aucun message n’est parti.">Supprimer</button>
            @elseif ($b['attente'])<button class="btn btn-ghost btn-sm" wire:click="basculer({{ $x->id }})">{{ $x->stopped_at ? 'Reprendre' : 'Arrêter' }}</button>@endif</div>
        </div>
      @empty<div class="p-4"><x-empty title="Aucune diffusion programmée" text="Choisissez un groupe, un message, une date. Vous validez ensuite, et les messages partent seuls."><button class="btn btn-wa btn-sm" wire:click="programmer">Programmer une diffusion</button></x-empty></div>@endforelse
    </x-panel>
    <p class="ch-note mt-3">Les messages partent entre 8 h et 20 h, quelques-uns par minute, dans la limite de {{ $n(\App\Services\WhatsappApi::plafond()) }} personnes par 24 heures. Le reste continue le lendemain.</p>
  @endif

  @if ($o === 'conversations')
    <div class="wam-conv {{ $this->n !== '' ? 'ouvert' : '' }}" wire:poll.10s.visible>
      <aside class="panel"><div class="p-3 border-bottom"><label class="search-field mb-0"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" placeholder="Nom ou numéro" wire:model.live.debounce.300ms="q" aria-label="Rechercher une conversation"></label></div>
        <div class="wam-liste">@forelse ($fils as $f)@php($nl = $this->n === $f->numero ? 0 : ($aLire[$f->numero] ?? 0))<button type="button" wire:click="ouvrir('{{ $f->numero }}')" wire:key="fl-{{ $f->numero }}" @class(['on' => $this->n === $f->numero, 'nl' => $nl])><b>{{ $f->nom ?: '+'.$f->numero }}</b><small>{{ $f->created_at->isToday() ? $f->created_at->format('H\hi') : $f->created_at->translatedFormat('j M') }}</small><span>{{ $f->sens === 'envoye' ? 'EVC : ' : '' }}{{ \Illuminate\Support\Str::limit($f->corps, 60) }}</span>@if ($nl)<em>{{ $nl }}</em>@endif</button>
          @empty<div class="p-4"><x-empty title="{{ $q ? 'Aucune conversation trouvée' : 'Aucune réponse reçue' }}" text="Les réponses à vos messages WhatsApp apparaîtront ici." /></div>@endforelse</div></aside>
      <section class="panel">@if ($this->n !== '' && $fil->isNotEmpty())
        <header><button type="button" class="btn btn-ghost btn-sm wam-retour" wire:click="ouvrir('')"><i class="fa-solid fa-arrow-left"></i>Retour</button><div><h2>{{ $nomFil ?: '+'.$this->n }}</h2><small>+{{ $this->n }}@if ($stop) · Ne veut plus être relancé@endif</small></div><button type="button" class="btn btn-ghost btn-sm" wire:click="basculerStop">{{ $stop ? 'Permettre les relances' : 'Ne plus relancer' }}</button></header>
        <div class="wam-fil" x-data x-init="$el.scrollTop = $el.scrollHeight" wire:key="fil-{{ $this->n }}-{{ $fil->last()->id }}">@foreach ($fil as $x)<div class="{{ $x->sens }}" wire:key="ms-{{ $x->id }}"><p>{!! nl2br($gras($x->corps)) !!}</p><small>{{ $x->created_at->translatedFormat('j M à H\hi') }}@if ($x->sens === 'envoye'){{ $x->auteur ? ', '.$x->auteur->name : '' }}, {{ mb_strtolower(\App\Models\WhatsappMessage::STATUTS[$x->statut] ?? '') }}@endif</small>@if ($x->erreur)<small class="text-danger">{{ $x->erreur }}</small>@endif</div>@endforeach</div>
        <footer>@if ($fin)<form wire:submit="repondre"><textarea rows="2" class="form-control @error('reponse') is-invalid @enderror" wire:model="reponse" placeholder="Votre réponse" aria-label="Votre réponse"></textarea><button class="btn btn-wa" wire:loading.attr="disabled" wire:target="repondre"><i class="fa-solid fa-paper-plane"></i>Envoyer</button></form>@error('reponse')<div class="small text-danger mt-1">{{ $message }}</div>@enderror<small class="muted">Réponse libre possible jusqu’au {{ $fin->translatedFormat('j M à H\hi') }}.</small>
          @else<p class="small muted mb-2">Plus de 24 heures depuis son dernier message : WhatsApp demande un modèle accepté.</p><div class="d-flex gap-2"><select class="form-select" wire:model="modeleReponse" aria-label="Modèle de message"><option value="">Choisir un modèle</option>@foreach ($modeles->whereNull('usage')->where('statut', 'approuve') as $x)<option value="{{ $x->id }}">{{ $x->titre }}</option>@endforeach</select><button type="button" class="btn btn-wa" wire:click="envoyerModele" wire:loading.attr="disabled">Envoyer</button></div>@error('modeleReponse')<div class="small text-danger mt-1">{{ $message }}</div>@enderror @endif</footer>
        @else<div class="p-5"><x-empty title="Choisissez une conversation" text="Les échanges avec la personne s’affichent ici." /></div>@endif</section>
    </div>
  @endif

  @if ($o === 'modeles')
    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3"><p class="ch-note m-0" style="max-width:62ch">Meta doit accepter chaque message type avant le premier envoi. Un texte modifié repasse en examen.</p><div class="d-flex gap-2"><button class="btn btn-ghost" wire:click="actualiserModeles" wire:loading.attr="disabled"><i class="fa-solid fa-rotate"></i>Actualiser</button><button class="btn btn-primary" wire:click="modifierModele"><i class="fa-solid fa-plus"></i>Nouveau modèle</button></div></div>
    <div class="wam-modeles">@foreach ($modeles as $x)<article class="panel" wire:key="mo-{{ $x->id }}"><header><h2>{{ $x->titre }}</h2><div><x-pill :tone="$S[$x->statut][1]">{{ $S[$x->statut][0] }}</x-pill> <span class="muted small">{{ \App\Models\WhatsappModele::CATEGORIES[$x->categorie] ?? '' }}{{ $x->usage ? ', relance automatique' : '' }}</span></div></header>
      <div class="wa-bulle">{!! $gras($x->corps) !!}</div>@if ($x->motif)<p class="small text-danger mb-0">{{ $x->motif }}</p>@endif
      <footer>@if (in_array($x->statut, ['brouillon', 'refuse'], true))<button class="btn btn-wa btn-sm" wire:click="soumettre({{ $x->id }})" wire:loading.attr="disabled" @disabled(! $connecte)>Soumettre à Meta</button>@endif @if ($x->pret())<button class="btn btn-ghost btn-sm" wire:click="ouvrirEssai({{ $x->id }})">Envoyer un essai</button>@endif<button class="btn btn-ghost btn-sm" wire:click="modifierModele({{ $x->id }})">Modifier</button></footer></article>@endforeach</div>
  @endif

  @if ($o === 'automatique')
    <x-panel title="Relances qui partent seules" :p0="true">@foreach ($modeles->whereNotNull('usage') as $x)@php([$t, $quand] = \App\Models\WhatsappModele::USAGES[$x->usage])
      <div class="row-item" wire:key="au-{{ $x->id }}"><div class="ri-main"><div class="ri-t">{{ $t }} <x-pill :tone="$x->actif && $x->pret() && $connecte ? 'ok' : 'mute'">{{ $x->actif ? ($x->pret() && $connecte ? 'Allumée' : 'En attente') : 'Éteinte' }}</x-pill></div><div class="ri-s">{{ $quand }} L’e-mail habituel part toujours.</div>@unless ($x->pret())<div class="ri-s">Modèle : {{ lcfirst($S[$x->statut][0]) }}.</div>@endunless</div>
        <div class="d-flex gap-2"><button class="btn btn-ghost btn-sm" wire:click="modifierModele({{ $x->id }})">Voir le message</button><button class="btn {{ $x->actif ? 'btn-ghost' : 'btn-wa' }} btn-sm" wire:click="basculerAuto({{ $x->id }})">{{ $x->actif ? 'Éteindre' : 'Allumer' }}</button></div></div>@endforeach</x-panel>
    <p class="ch-note mt-3">Une personne qui a répondu STOP ne reçoit plus aucune relance WhatsApp.</p>
  @endif

  @if ($o === 'connexion')
    <div class="wam-cnx"><section class="panel p-4"><h2>{{ $connecte ? 'WhatsApp est connecté' : 'Connecter le numéro des relances' }}</h2>
      <p class="muted">Numéro prévu : <b>+{{ \App\Models\Setting::get('whatsapp_relances') }}</b>.@if ($connecte) {{ $n($joints) }} personne{{ $joints > 1 ? 's' : '' }} jointe{{ $joints > 1 ? 's' : '' }} ces dernières 24 heures.@endif</p>
      @if ($connecte && $reglages && \App\Services\WhatsappApi::fournisseur() === 'meta')<div class="alert-strip {{ $branche ? 'as-ok' : 'as-warn' }} mb-3"><i class="fa-solid {{ $branche ? 'fa-circle-check' : 'fa-inbox' }}"></i><span><b>{{ $branche ? 'Réception des réponses activée.' : 'Les réponses n’arrivent pas encore ici.' }}</b> {{ $branche ? 'Réglée chez Meta le '.\Illuminate\Support\Carbon::parse($branche)->translatedFormat('j F Y à H\hi').'.' : 'MY EVC peut faire ce réglage chez Meta, sans rien à copier.' }} <button type="button" class="ch-lien" wire:click="brancher" wire:loading.attr="disabled" wire:target="brancher">{{ $branche ? 'Refaire le réglage' : 'Activer la réception' }}</button>@if ($branche)<span class="d-block small mt-1 {{ $temoin && ! $temoin['ok'] ? 'text-danger' : '' }}" wire:poll.10s.visible>{{ ! $temoin ? 'Meta n’a encore rien envoyé.' : 'Dernier appel de Meta : '.\Illuminate\Support\Carbon::parse($temoin['le'])->translatedFormat('j F à H\hi').($temoin['ok'] ? ', accepté.' : ', refusé : la clé secrète de l’application n’est plus la bonne.') }}</span>@endif @error('brancher')<span class="d-block text-danger mt-1">{{ $message }}</span>@enderror</span></div>@endif
      @if ($reglages)<form wire:submit="connecter">
        <fieldset class="mb-3"><legend class="form-label fs-6">Comment ce numéro est-il utilisé ?</legend>
          <label class="form-check"><input type="radio" class="form-check-input" value="meta" wire:model.live="c.fournisseur"><span class="form-check-label"><b>Le numéro sert seulement à MY EVC</b>, en direct avec Meta, sans abonnement. Il ne doit pas avoir de compte WhatsApp</span></label>
          <label class="form-check mt-2"><input type="radio" class="form-check-input" value="360dialog" wire:model.live="c.fournisseur"><span class="form-check-label"><b>Le numéro reste aussi sur le téléphone</b> (application WhatsApp Business), par le prestataire 360dialog (abonnement mensuel)</span></label></fieldset>
        <div class="row g-3">
          <div class="col-12"><label class="form-label" for="wc-cle">{{ $c['fournisseur'] === 'meta' ? 'Jeton d’accès permanent' : 'Clé API 360dialog' }}</label><input id="wc-cle" type="password" autocomplete="off" class="form-control @error('c.cle') is-invalid @enderror" wire:model="c.cle" placeholder="{{ $connecte ? 'Clé enregistrée. Laissez vide pour la garder' : '' }}">@error('c.cle')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          @if ($c['fournisseur'] === 'meta')
          <div class="col-md-6"><label class="form-label" for="wc-num">Identifiant du numéro (Phone number ID)</label><input id="wc-num" inputmode="numeric" class="form-control @error('c.numero_id') is-invalid @enderror" wire:model="c.numero_id">@error('c.numero_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-md-6"><label class="form-label" for="wc-cpt">Identifiant du compte WhatsApp (WABA ID)</label><input id="wc-cpt" inputmode="numeric" class="form-control @error('c.compte_id') is-invalid @enderror" wire:model="c.compte_id">@error('c.compte_id')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-12"><label class="form-label" for="wc-sec">Clé secrète de l’application Meta</label><input id="wc-sec" type="password" autocomplete="off" class="form-control @error('c.secret') is-invalid @enderror" wire:model="c.secret" placeholder="{{ $connecte ? 'Clé enregistrée. Laissez vide pour la garder' : '' }}">@error('c.secret')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>@endif
          <div class="col-md-6"><label class="form-label" for="wc-pl">Personnes jointes par 24 heures, au plus</label><input id="wc-pl" type="number" min="1" class="form-control @error('c.plafond') is-invalid @enderror" wire:model="c.plafond"><div class="form-text">Meta commence à 250.</div>@error('c.plafond')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</div>
        </div>
        <div class="d-flex flex-wrap gap-2 mt-3"><button class="btn btn-wa" wire:loading.attr="disabled">{{ $connecte ? 'Enregistrer' : 'Connecter' }}</button>@if ($connecte)<button type="button" class="btn btn-ghost" wire:click="deconnecter" wire:confirm="Déconnecter WhatsApp ? Plus aucun message ne partira.">Déconnecter</button>@endif</div>
        <p class="small muted mt-3 mb-0">Les clés sont chiffrées et ne sont jamais réaffichées. Ne les envoyez ni par message ni par e-mail.</p></form>
      @else<p>Seul un administrateur ayant accès aux paramètres peut connecter le numéro.</p>@endif</section>
      @if ($reglages)<section class="panel p-4"><h2>Ce qu’il faut préparer</h2><ol class="wam-etapes">
        <li>Un compte Meta Business au nom de l’École Virtuelle des Créatifs, avec un moyen de paiement.</li>
        @if ($c['fournisseur'] === 'meta')<li>Une application Meta de type Entreprise, avec le produit WhatsApp, où le numéro est ajouté.</li>@else<li>Le numéro actif depuis au moins 7 jours dans l’application <b>WhatsApp Business</b> du téléphone.</li><li>Un compte 360dialog, où vous reliez ce numéro en choisissant de garder l’application.</li>@endif
        <li>La clé, à coller dans ce formulaire.</li>
        @if ($c['fournisseur'] === 'meta')<li>Le bouton « Activer la réception », pour recevoir les réponses. En secours, à la main chez Meta :<details class="mt-2"><summary>Adresse et jeton de vérification</summary><input class="form-control mt-2" readonly value="{{ $adresse }}" onclick="this.select()" aria-label="Adresse du webhook"><input class="form-control mt-2" readonly value="{{ $jeton }}" onclick="this.select()" aria-label="Jeton de vérification"><p class="small muted mt-2 mb-0">Champs à cocher : « messages » et « message_template_status_update ».</p></details></li>
        @else<li>Cette adresse, à coller chez 360dialog comme « webhook », pour recevoir les réponses :<input class="form-control mt-2" readonly value="{{ $adresse }}" onclick="this.select()" aria-label="Adresse du webhook"></li>@endif
        <li>Dans « Modèles de message », soumettez vos messages à Meta.</li></ol></section>@endif</div>
  @endif

  @if ($fenetre === 'diffusion')
    <x-modal title="Programmer une diffusion" icon="fa-calendar-plus" size="modal-lg">
      <fieldset class="mb-3"><legend class="form-label fs-6">Destinataires</legend>@foreach (\App\Support\Publics::LISTE as $k => [$l])@continue(! $nb[$k])<label class="form-check"><input type="checkbox" class="form-check-input" value="{{ $k }}" wire:model.live="d.publics"><span class="form-check-label">{{ $l }} <span class="muted">({{ $nb[$k] }})</span></span></label>@endforeach
        @error('d.publics')<div class="small text-danger">{{ $message }}</div>@enderror</fieldset>
      <div class="mb-3"><label class="form-label" for="wd-mod">Message</label><select id="wd-mod" class="form-select @error('d.modele') is-invalid @enderror" wire:model.live="d.modele">@foreach ($modeles->whereNull('usage') as $x)<option value="{{ $x->id }}">{{ $x->titre }} ({{ lcfirst($S[$x->statut][0]) }})</option>@endforeach</select>@error('d.modele')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if ($choisi)<div class="wa-bulle mt-2">{!! $gras($choisi->texte(['nom' => $vises->first()['name'] ?? null])) !!}</div>@endif</div>
      <div class="row g-3"><div class="col-12"><label class="form-label" for="wd-nom">Nom de la diffusion (pour vous seulement)</label><input id="wd-nom" maxlength="150" class="form-control @error('d.nom') is-invalid @enderror" wire:model="d.nom">@error('d.nom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="wd-jour">Date</label><input id="wd-jour" type="date" min="{{ today()->format('Y-m-d') }}" class="form-control @error('d.jour') is-invalid @enderror" wire:model="d.jour">@error('d.jour')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-sm-6"><label class="form-label" for="wd-heure">Heure d’Abidjan</label><input id="wd-heure" type="time" min="08:00" max="19:59" class="form-control @error('d.heure') is-invalid @enderror" wire:model="d.heure">@error('d.heure')<div class="invalid-feedback">{{ $message }}</div>@enderror</div></div>
      <p class="mt-3 mb-0"><b>{{ $n($vises->count()) }} personne{{ $vises->count() > 1 ? 's' : '' }}</b>, environ <b>{{ $n($cout) }} FCFA</b> facturés par Meta. <span class="muted">Chacune n’est comptée qu’une fois ; les désabonnés, les STOP et les étudiants en cours sont écartés.</span></p>
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-wa" wire:click="enregistrerDiffusion" wire:loading.attr="disabled">Programmer</button></x-slot:footer>
    </x-modal>
  @elseif ($fenetre === 'valider' && isset($aValider))
    <x-modal title="Valider l’envoi" icon="fa-check">
      <p>« {{ $aValider->sujet }} » partira {{ $aValider->programmee_le->isPast() ? 'dès maintenant' : 'le '.$aValider->programmee_le->translatedFormat('l j F à H\hi') }}, pour <b>{{ $n($nbValider) }} personne{{ $nbValider > 1 ? 's' : '' }}</b> et environ <b>{{ $n($coutValider) }} FCFA</b>.</p>
      @if ($aValider->modele)<div class="wa-bulle">{!! $gras($aValider->modele->texte(['nom' => $premier])) !!}</div>@endif
      @if ($aValider->modele?->categorie === 'MARKETING')<p class="small muted mt-3 mb-0">WhatsApp demande d’écrire seulement aux personnes qui ont accepté d’être contactées. Trop de signalements font baisser la limite d’envoi du numéro.</p>@endif
      @if ($obstacle)<div class="alert-strip as-warn mt-3"><i class="fa-solid fa-hand"></i><span>{{ $obstacle }}</span></div>@endif @error('valider')@unless ($obstacle)<div class="small text-danger mt-2">{{ $message }}</div>@endunless @enderror
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Fermer</button><button type="button" class="btn btn-wa" wire:click="valider" wire:loading.attr="disabled" @disabled($obstacle)>Valider l’envoi</button></x-slot:footer>
    </x-modal>
  @elseif ($fenetre === 'modele')
    @php($mo = $cible ? $modeles->firstWhere('id', $cible) : null)
    <x-modal :title="$mo ? 'Modifier le modèle' : 'Nouveau modèle'" icon="fa-pen" size="modal-lg">
      <div class="row g-3"><div class="col-md-7"><label class="form-label" for="wm-t">Nom du modèle</label><input id="wm-t" maxlength="120" class="form-control @error('m.titre') is-invalid @enderror" wire:model="m.titre">@error('m.titre')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-md-5"><label class="form-label" for="wm-c">Type</label><select id="wm-c" class="form-select" wire:model="m.categorie"><option value="MARKETING">Promotion</option><option value="UTILITY">Suivi (dossier, paiement, cours)</option></select></div>
        <div class="col-12"><label class="form-label" for="wm-m">Message</label><textarea id="wm-m" rows="10" maxlength="900" class="form-control @error('m.corps') is-invalid @enderror" wire:model="m.corps"></textarea>@error('m.corps')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror<div class="form-text">Mots remplacés pour chaque personne : {{ '{'.implode('}, {', $mo ? $mo->permis() : ['nom']).'}' }}. *texte* s’affiche en gras.</div></div></div>
      @if ($mo && $mo->statut !== 'brouillon')<div class="alert-strip as-info mt-3"><i class="fa-solid fa-circle-info"></i><span>Si vous changez le texte ou le type, Meta devra l’accepter de nouveau.{{ $mo->usage ? ' La relance automatique s’arrête en attendant.' : '' }}</span></div>@endif
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-primary" wire:click="enregistrerModele">Enregistrer</button></x-slot:footer>
    </x-modal>
  @elseif ($fenetre === 'essai')
    <x-modal title="Envoyer un essai" icon="fa-paper-plane"><label class="form-label" for="we-n">Votre numéro WhatsApp, avec l’indicatif</label><input id="we-n" type="tel" class="form-control @error('essai') is-invalid @enderror" wire:model="essai" placeholder="+225 07 00 00 00 00">@error('essai')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <x-slot:footer><button type="button" class="btn btn-ghost" wire:click="closeModal">Annuler</button><button type="button" class="btn btn-wa" wire:click="envoyerEssai" wire:loading.attr="disabled">Envoyer</button></x-slot:footer></x-modal>
  @endif
</div>
