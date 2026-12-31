@php($R = \App\Support\Excellence::class)
<div>
  <nav class="reco-tabs" aria-label="EVC Excellence">
    @foreach (['studio' => 'Studio Creative', 'jury' => 'Jury', 'intensif' => 'Studio Intensif', 'suivi' => 'Certification'] as $k => $l)
      @continue($k === 'jury' && auth()->user()->space() === 'formateur')
      <button type="button" class="{{ $vue === $k ? 'on' : '' }}" wire:click="voir('{{ $k }}')" @if ($vue === $k) aria-current="page" @endif>{{ $l }}</button>
    @endforeach
  </nav>
  <div class="filters-row mb-3 exc-filt">
    @if ($vue !== 'jury')
    <select class="form-select" wire:model.live="formation" aria-label="Formation">@foreach ($formations as $x)<option value="{{ $x->id }}">{{ $x->short_name }}</option>@endforeach</select>
    <select class="form-select" wire:model.live="promotion" aria-label="Session">@foreach ($promotions as $x)<option value="{{ $x->id }}">{{ $x->name }}{{ $x->excellence ? ' · Excellence' : '' }}</option>@endforeach</select>
    @endif
    <span class="flex-grow-1"></span>
    @if ($vue === 'jury')<button class="btn btn-primary" wire:click="ouvrirJure"><i class="fa-solid fa-user-plus"></i>Ajouter un membre</button>@endif
    @if ($vue === 'studio')
      <button class="btn btn-ghost" wire:click="ouvrirGroupe"><i class="fa-solid fa-plus"></i>Nouveau groupe</button>
      <button class="btn btn-primary" wire:click="ouvrirRepartition" @disabled($libres->isEmpty())><i class="fa-solid fa-shuffle"></i>Répartir automatiquement</button>
    @elseif ($vue === 'intensif')
      <button class="btn btn-primary" wire:click="ouvrirProgrammation" @disabled($aConvoquer->isEmpty())><i class="fa-solid fa-calendar-plus"></i>Programmer les passages</button>
    @endif
  </div>
  @foreach (['groupe', 'repartition', 'programmation'] as $k) @error($k)<div class="alert-strip as-warn mb-3" role="alert"><i class="fa-solid fa-triangle-exclamation"></i><span>{{ $message }}</span></div>@enderror @endforeach

  @if ($vue === 'jury')
    <p class="muted">Enregistrez ici les membres du jury. Quand vous envoyez un projet, chacun reçoit automatiquement un e-mail avec son lien privé et note en ligne, sans créer de compte.</p>
    <x-panel :p0="true">
      @forelse ($jures as $j)
        <div class="row-item" wire:key="j{{ $j->id }}"><x-avatar liste :name="$j->nom" /><div class="ri-main"><div class="ri-t">{{ $j->nom }} @unless ($j->actif)<x-pill tone="mute" nodot>Désactivé</x-pill>@endunless</div>
          <div class="ri-s">{{ $j->email }}@if ($j->fonction) · {{ $j->fonction }}@endif · {{ $j->formation?->short_name ?? 'Toutes les formations' }}</div></div>
          <span class="small muted text-nowrap">{{ $j->rendues_count }} / {{ $j->evaluations_count }} notes rendues</span>
          <button class="btn btn-ghost btn-sm" wire:click="ouvrirJure({{ $j->id }})" aria-label="Modifier {{ $j->nom }}"><i class="fa-solid fa-pen"></i></button><button class="btn btn-ghost btn-sm text-danger" wire:click="supprimerJure({{ $j->id }})" wire:confirm="Retirer {{ $j->nom }} du jury ?" aria-label="Retirer {{ $j->nom }}"><i class="fa-solid fa-trash"></i></button></div>
      @empty
        <div class="p-4"><x-empty title="Aucun membre du jury" text="Ajoutez un nom et une adresse e-mail pour commencer." /></div>
      @endforelse
    </x-panel>
  @elseif (! $fm || ! $pm)
    <x-panel><x-empty title="Choisissez une formation et une session" /></x-panel>
  @elseif ($vue === 'studio')
    <x-panel :title="$libres->count().' étudiant(s) sans groupe'" class="mb-3" :p0="true">
      @forelse ($libres as $s)
        <div class="row-item" wire:key="l{{ $s->id }}"><x-avatar liste :src="$s->photoUrl()" :name="$s->user->name" /><div class="ri-main"><div class="ri-t">{{ $s->user->name }}</div><div class="ri-s">{{ $s->matricule }}</div></div>
          @php($ouverts = $groupes->whereIn('status', \App\Models\StudioGroupe::DEPOT))
          @if ($ouverts->isNotEmpty())<select class="form-select exc-sel" aria-label="Placer {{ $s->user->name }} dans un groupe" wire:change="placer({{ $s->id }}, $event.target.value)"><option value="">Placer dans…</option>@foreach ($ouverts as $g)<option value="{{ $g->id }}">{{ $g->nom }} ({{ $g->membres->count() }})</option>@endforeach</select>@endif</div>
      @empty
        <p class="p-3 mb-0 muted">Tous les étudiants de cette session ont un groupe.</p>
      @endforelse
    </x-panel>
    <div class="exc-cards">
      @foreach ($groupes as $g)
        @php([$sl, $st] = \App\Models\StudioGroupe::STATUSES[$g->status])
        <section class="panel" wire:key="g{{ $g->id }}"><div class="panel-h"><h2>{{ $g->nom }}</h2><div class="tools"><x-pill :tone="$g->enRetard() ? 'bad' : $st">{{ $g->enRetard() ? 'En retard' : $sl }}</x-pill></div></div>
          <div class="panel-b">
            <p class="mb-2"><b>{{ $g->projet ?: 'Projet à définir' }}</b>@if ($g->due_on)<span class="muted small d-block">Dépôt attendu le {{ $g->due_on->translatedFormat('j F Y') }}</span>@endif</p>
            @if ($g->status === 'jury')<p class="small {{ $g->jury_due_at->isPast() ? 'text-danger' : 'muted' }}">Évaluation à rendre avant le {{ $g->jury_due_at->translatedFormat('j F à H\hi') }}</p>@endif
            @if ($g->evaluations->isNotEmpty() && $g->status !== 'evalue')
              <p class="small muted mb-0">Jury</p><ul class="exc-mb exc-jury">@foreach ($g->evaluations as $e)@php([$el, $et] = $e->etat())<li><span>{{ $e->membre->nom }}@if ($e->decline_motif)<small class="muted d-block">{{ $e->decline_motif }}</small>@endif</span><span class="text-nowrap"><x-pill :tone="$et">{{ $el }}</x-pill>@if ($e->ouverte())<button class="btn btn-quiet btn-sm ms-1" wire:click="relancerJure({{ $e->id }})">{{ $e->envoye_at ? 'Relancer' : 'Renvoyer' }}</button>@endif</span></li>@endforeach</ul>
            @endif
            @if ($g->status === 'jury' && ($reste = $jures->whereNotIn('id', $g->evaluations->pluck('jury_membre_id')))->isNotEmpty())
              <select class="form-select mb-3" aria-label="Envoyer à un membre du jury" wire:change="ajouterJure({{ $g->id }}, $event.target.value)"><option value="">Envoyer à un membre du jury…</option>@foreach ($reste as $j)<option value="{{ $j->id }}">{{ $j->nom }}</option>@endforeach</select>
            @endif
            <p class="small muted mb-0">Étudiants</p>
            <ul class="exc-mb">
              @forelse ($g->membres as $m)
                <li><span>{{ $m->student->user->name }}</span>@if ($g->status === 'evalue')<b class="{{ $m->valide() ? 'text-success' : 'text-danger' }}">{{ str_replace('.', ',', $m->note()) }}/100</b>@elseif ($g->status !== 'jury')<button class="btn btn-quiet btn-sm" wire:click="retirer({{ $m->id }})" wire:confirm="Retirer {{ $m->student->user->name }} de ce groupe ?">Retirer</button>@endif</li>
              @empty
                <li class="muted">Aucun étudiant pour le moment</li>
              @endforelse
            </ul>
            @if ($g->noteProjet() !== null)<p class="small mb-2">Projet : <b>{{ $g->noteProjet() }}/100</b>@if ($g->presentable()) <x-pill tone="ok" nodot>Présentable au public</x-pill>@endif</p>@endif
            <div class="d-flex flex-wrap gap-2">
              @if ($g->path)<a class="btn btn-ghost btn-sm" href="{{ route('fichier.studio', $g) }}"><i class="fa-solid fa-download"></i>Fichier</a>@endif
              @if ($g->lien)<a class="btn btn-ghost btn-sm" href="{{ $g->lien }}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-link"></i>Lien</a>@endif
              @if ($g->status === 'depose')<button class="btn btn-primary btn-sm" wire:click="ouvrirControle({{ $g->id }})">Contrôler</button>@endif
              @if ($g->status === 'jury')<button class="btn btn-primary btn-sm" wire:click="ouvrirJury({{ $g->id }})">{{ $g->evaluations->whereNull('decline_at')->isNotEmpty() ? 'Délibérer' : 'Évaluer' }}</button>@endif
              @if ($g->status !== 'evalue')<button class="btn btn-quiet btn-sm" wire:click="ouvrirGroupe({{ $g->id }})"><i class="fa-solid fa-pen"></i>Modifier</button>@endif
              @if ($g->membres->isEmpty() && $g->status === 'ouvert')<button class="btn btn-quiet btn-sm text-danger" wire:click="supprimerGroupe({{ $g->id }})">Supprimer</button>@endif
            </div>
          </div></section>
      @endforeach
    </div>
    @if ($groupes->isEmpty())<x-panel><x-empty title="Aucun groupe" text="Créez un groupe ou répartissez les étudiants automatiquement." /></x-panel>@endif

  @elseif ($vue === 'intensif')
    <p class="muted">{{ $aConvoquer->count() }} étudiant(s) à convoquer. Un passage dure 2 h 30 : entretien 20 min, brief 10, face à l’écran 90, retour 15, débrief 15.</p>
    <x-panel title="Passages" :p0="true">
      @forelse ($passages as $p)
        @php([$sl, $st] = \App\Models\StudioIntensif::STATUSES[$p->status])
        <div class="row-item exc-pass" wire:key="p{{ $p->id }}"><span class="exc-date"><b>{{ $p->starts_at->translatedFormat('j M') }}</b>{{ $p->starts_at->format('H\hi') }}</span>
          <div class="ri-main"><div class="ri-t">{{ $p->student->user->name }} <x-pill :tone="$p->note() !== null && $p->note() < $R::SEUIL ? 'bad' : $st">{{ $p->note() !== null ? $p->note().'/100' : $sl }}</x-pill></div>
            <div class="ri-s">{{ $p->student->matricule }}@if ($p->lieu) · {{ $p->lieu }}@endif @if ($p->report_utilise) · report déjà utilisé @endif</div>
            @if ($p->status === 'report_demande')<div class="ri-s">Motif : {{ $p->report_motif }}</div>@endif</div>
          <div class="d-flex flex-wrap gap-2">
            @if ($p->status === 'convoque' && $p->starts_at->isPast())<button class="btn btn-primary btn-sm" wire:click="ouvrirNotation({{ $p->id }})">Noter</button><button class="btn btn-ghost btn-sm" wire:click="absent({{ $p->id }})" wire:confirm="Noter {{ $p->student->user->name }} absent ?">Absent</button>@endif
            @if ($p->status !== 'evalue')<button class="btn btn-ghost btn-sm" wire:click="ouvrirDate({{ $p->id }})">{{ $p->status === 'report_demande' ? 'Répondre' : 'Changer la date' }}</button>@endif
            @if ($p->status === 'convoque' && $p->starts_at->isFuture())<button class="btn btn-quiet btn-sm text-danger" wire:click="annulerPassage({{ $p->id }})" wire:confirm="Annuler ce passage ? L’étudiant sera prévenu.">Annuler</button>@endif
          </div></div>
      @empty
        <div class="p-4"><x-empty title="Aucun passage programmé" text="L’ordre est tiré au sort et chaque étudiant reçoit sa convocation." /></div>
      @endforelse
    </x-panel>

  @elseif (! $pm->excellence)
    <x-panel><x-empty title="Programme non activé pour cette session" text="Les 8 conditions s’appliquent aux sessions où « Programme EVC Excellence » est activé dans Formations et sessions, avant les inscriptions. Rien n’est rétroactif." /></x-panel>
  @else
    <div class="panel tbl"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Étudiant</th><th>Situation</th><th>Conditions</th><th class="text-end">Score</th><th>Conseil</th><th></th></tr></thead><tbody>
      @forelse ($dossiers as $d)
        <tr wire:key="d{{ $d['s']->id }}"><td style="min-width:170px"><b>{{ $d['s']->user->name }}</b><div class="small muted mono">{{ $d['s']->matricule }}</div></td>
          <td style="min-width:210px"><x-pill :tone="$R::COULEURS[$d['couleur']][1]">{{ $R::COULEURS[$d['couleur']][0] }}</x-pill>@if ($d['alertes'])<div class="small muted mt-1">{{ implode(' · ', $d['alertes']) }}</div>@endif</td>
          <td class="text-nowrap">{{ collect($d['conditions'])->where(1, true)->count() }} / 8</td>
          <td class="text-end text-nowrap">{{ $d['score'] !== null ? str_replace('.', ',', $d['score']) : '—' }}</td>
          <td>@if ($d['dossier']?->decision)<x-pill :tone="$R::DECISIONS[$d['dossier']->decision][1]">{{ $R::DECISIONS[$d['dossier']->decision][0] }}</x-pill>@if ($d['dossier']->mention)<div class="small muted mt-1">{{ $d['dossier']->mention }}</div>@endif @elseif ($d['pret'])<x-pill tone="ok">Prêt pour le conseil</x-pill>@else<span class="muted">—</span>@endif</td>
          <td class="table-actions"><button class="btn btn-ghost btn-sm" wire:click="ouvrirDossier({{ $d['s']->id }})">Ouvrir</button></td></tr>
      @empty
        <tr><td colspan="6"><x-empty title="Aucun étudiant en cours dans cette session" /></td></tr>
      @endforelse
    </tbody></table></div></div>
  @endif

  @if ($fenetre === 'groupe')
    <x-modal :title="$cible ? 'Modifier le groupe' : 'Nouveau groupe'" icon="fa-people-group"><div class="row g-3">
      <div class="col-12"><label class="form-label" for="gn">Nom</label><input class="form-control" id="gn" wire:model="f.nom" placeholder="Laissez vide pour un nom automatique"></div>@include('livewire.gestion._projet-studio')</div>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrerGroupe">Enregistrer</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'repartir')
    <x-modal title="Répartir automatiquement" icon="fa-shuffle"><p>{{ $libres->count() }} étudiant(s) sans groupe seront tirés au sort dans des groupes équilibrés. Chacun est prévenu.</p><div class="row g-3">
      <div class="col-sm-6"><label class="form-label" for="gt">Étudiants par groupe</label><input class="form-control @error('f.taille') is-invalid @enderror" type="number" min="2" max="12" id="gt" wire:model="f.taille">@error('f.taille')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>@include('livewire.gestion._projet-studio')</div>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="repartir" wire:loading.attr="disabled">Créer les groupes</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'controle' && $cibleGroupe)
    <x-modal title="Contrôler avant le jury" icon="fa-clipboard-check"><p><b>{{ $cibleGroupe->nom }}</b> · déposé le {{ $cibleGroupe->depose_at->translatedFormat('j F à H\hi') }}</p>
      @if ($cibleGroupe->message)<p class="exc-pre">{{ $cibleGroupe->message }}</p>@endif
      @foreach ($cibleGroupe->membres as $m)<p class="small mb-2"><b>{{ $m->student->user->name }}</b><br><span class="exc-pre">{{ $m->part ?: 'Part personnelle non décrite' }}</span></p>@endforeach
      <h3 class="h6 mt-4">Envoyer à ces membres du jury</h3>
      @forelse ($jures as $j)<div class="form-check"><input class="form-check-input" type="checkbox" id="ju{{ $j->id }}" value="{{ $j->id }}" wire:model="f.jures"><label class="form-check-label" for="ju{{ $j->id }}"><b>{{ $j->nom }}</b> <span class="muted">{{ $j->email }}</span></label></div>@empty<p class="small muted">Aucun membre enregistré pour cette formation. Ajoutez-les dans l’onglet Jury, sinon l’équipe évalue elle-même le projet.</p>@endforelse
      <label class="form-label mt-4" for="cr">Corrections demandées</label><textarea class="form-control @error('f.retour') is-invalid @enderror" id="cr" rows="3" wire:model="f.retour" placeholder="Seulement si le projet doit être corrigé"></textarea>@error('f.retour')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <x-slot:footer><button class="btn btn-ghost" wire:click="controler(false)">Demander des corrections</button><button class="btn btn-primary" wire:click="controler(true)">Envoyer au jury</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'jury' && $cibleGroupe)
    <x-modal title="Évaluation du jury" icon="fa-scale-balanced" size="modal-lg"><p><b>{{ $cibleGroupe->nom }}</b>@if ($cibleGroupe->projet) · {{ $cibleGroupe->projet }}@endif</p>
      @php($ev = $cibleGroupe->evaluations()->with('membre')->whereNull('decline_at')->get())
      @if ($ev->isNotEmpty())<div class="alert-strip {{ $ev->every('rendu_at') ? 'as-ok' : 'as-warn' }} mb-3"><i class="fa-solid fa-scale-balanced"></i><span><b class="at">{{ $ev->whereNotNull('rendu_at')->count() }} note(s) rendue(s) sur {{ $ev->count() }}</b>{{ $ev->whereNotNull('rendu_at')->isEmpty() ? 'Aucune note pour le moment : attendez le jury ou relancez-le.' : 'La moyenne du jury est préremplie : '.$ev->whereNotNull('rendu_at')->map(fn ($e) => $e->membre->nom.' '.$R::total($e->notes, $R::STUDIO).'/100')->implode(', ').'.' }}</span></div>@endif
      <h3 class="h6">Le projet, sur 100</h3>@include('livewire.gestion._grille', ['bareme' => $R::STUDIO, 'champ' => 'notes'])
      <h3 class="h6 mt-4">Part personnelle, sur 100</h3><p class="small muted">60 % projet, 40 % part personnelle. Il faut 70/100, dont au moins 60/100 sur la part personnelle.</p>
      @foreach ($cibleGroupe->membres as $m)<div class="exc-part"><label for="pp{{ $m->id }}"><b>{{ $m->student->user->name }}</b><span class="small muted exc-pre">{{ $m->part ?: 'Part non décrite' }}</span></label><div><input class="form-control @error('perso.'.$m->id) is-invalid @enderror" type="number" min="0" max="100" id="pp{{ $m->id }}" wire:model="perso.{{ $m->id }}">@error('perso.'.$m->id)<div class="invalid-feedback">{{ $message }}</div>@enderror</div></div>@endforeach
      <h3 class="h6 mt-4">Contrôles avant présentation publique</h3>@foreach ($R::CONTROLES as $k => [$l, $d])<div class="form-check"><input class="form-check-input" type="checkbox" id="ct{{ $k }}" wire:model="controles.{{ $k }}"><label class="form-check-label" for="ct{{ $k }}"><b>{{ $l }}</b> <span class="muted">{{ $d }}</span></label></div>@endforeach
      <label class="form-label mt-3" for="ja">Avis du jury</label><textarea class="form-control" id="ja" rows="3" wire:model="f.avis"></textarea>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="evaluer" wire:confirm="Publier l’évaluation ? Les étudiants reçoivent leur note et elle ne se modifie plus.">Publier l’évaluation</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'jure')
    <x-modal :title="$cible ? 'Modifier le membre du jury' : 'Ajouter un membre du jury'" icon="fa-user-tie"><div class="row g-3">
      @foreach (['nom' => ['Nom complet', 'text', ''], 'email' => ['Adresse e-mail', 'email', ''], 'fonction' => ['Fonction ou entreprise', 'text', 'Facultatif']] as $k => [$l, $t, $ph])<div class="col-12"><label class="form-label" for="jm{{ $k }}">{{ $l }}</label><input class="form-control @error('f.'.$k) is-invalid @enderror" type="{{ $t }}" id="jm{{ $k }}" wire:model="f.{{ $k }}" placeholder="{{ $ph }}">@error('f.'.$k)<div class="invalid-feedback">{{ $message }}</div>@enderror</div>@endforeach
      <div class="col-12"><label class="form-label" for="jmf">Formation</label><select class="form-select" id="jmf" wire:model="f.formation_id"><option value="">Toutes les formations</option>@foreach ($formations as $x)<option value="{{ $x->id }}">{{ $x->short_name }}</option>@endforeach</select></div>
      @if ($cible)<div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="jma" wire:model="f.actif"><label class="form-check-label" for="jma">Reçoit les nouveaux projets</label></div></div>@endif</div>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrerJure">Enregistrer</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'programmer')
    <x-modal title="Programmer le Studio Intensif" icon="fa-calendar-plus"><div class="row g-3">
      <div class="col-12"><label class="form-label" for="ie">Étudiants</label><select class="form-select" id="ie" wire:model="f.etudiant"><option value="">Tous ({{ $aConvoquer->count() }}), ordre tiré au sort</option>@foreach ($aConvoquer as $s)<option value="{{ $s->id }}">{{ $s->user->name }}</option>@endforeach</select></div>
      <div class="col-sm-6"><label class="form-label" for="ip">Premier jour</label><input class="form-control @if ($errors->has('f.premier') || $errors->has('premier')) is-invalid @endif" type="date" id="ip" min="{{ today()->addDays($R::PREAVIS_J)->toDateString() }}" wire:model="f.premier">@foreach (['f.premier', 'premier'] as $k) @error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror @endforeach</div>
      <div class="col-sm-6"><label class="form-label" for="ih">Heures de passage</label><input class="form-control @if ($errors->has('f.heures') || $errors->has('heures')) is-invalid @endif" id="ih" wire:model="f.heures">@foreach (['f.heures', 'heures'] as $k) @error($k)<div class="invalid-feedback">{{ $message }}</div>@enderror @endforeach<div class="form-text">Un étudiant par heure, tous les jours, week-ends compris.</div></div>
      <div class="col-12"><label class="form-label" for="il">Lieu ou lien de visioconférence</label><input class="form-control" id="il" wire:model="f.lieu"></div>
      <div class="col-12"><label class="form-label" for="ib">Briefs</label><textarea class="form-control" id="ib" rows="6" wire:model="f.briefs"></textarea><div class="form-text">Séparez plusieurs briefs par une ligne « --- » : un brief est tiré au sort pour chaque étudiant. Il reste secret jusqu’à la fin de son entretien.</div></div></div>
      @error('programmation')<p class="text-danger small mt-3 mb-0">{{ $message }}</p>@enderror
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="programmer" wire:loading.attr="disabled">Programmer et convoquer</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'date' && $ciblePassage)
    <x-modal title="Date du passage" icon="fa-calendar"><p><b>{{ $ciblePassage->student->user->name }}</b> · prévu le {{ $ciblePassage->starts_at->translatedFormat('l j F à H\hi') }}</p>@if ($ciblePassage->status === 'report_demande')<p class="exc-pre">{{ $ciblePassage->report_motif }}</p>@endif
      <label class="form-label" for="dq">Nouvelle date</label><input class="form-control @error('f.quand') is-invalid @enderror" type="datetime-local" id="dq" wire:model="f.quand">@error('f.quand')<div class="invalid-feedback">{{ $message }}</div>@enderror
      <div class="form-check mt-3"><input class="form-check-input" type="checkbox" id="dd" wire:model="f.decompte"><label class="form-check-label" for="dd">Compter comme le report de l’étudiant (un seul possible). Laissez décoché pour une panne.</label></div>
      <x-slot:footer>@if ($ciblePassage->status === 'report_demande')<button class="btn btn-ghost" wire:click="refuserReport">Refuser le report</button>@else<button class="btn btn-ghost" wire:click="closeModal">Annuler</button>@endif<button class="btn btn-primary" wire:click="reporter">Fixer cette date</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'noter' && $ciblePassage)
    <x-modal title="Noter le Studio Intensif" icon="fa-stopwatch" size="modal-lg"><p><b>{{ $ciblePassage->student->user->name }}</b> · {{ $ciblePassage->starts_at->translatedFormat('j F à H\hi') }}</p>@if ($ciblePassage->brief)<details class="mb-3"><summary>Voir le brief</summary><p class="exc-pre mt-2">{{ $ciblePassage->brief }}</p></details>@endif
      @include('livewire.gestion._grille', ['bareme' => $R::INTENSIF, 'champ' => 'notes'])
      <label class="form-label mt-3" for="na">Avis sur l’entretien, sans note (réservé à l’équipe)</label><textarea class="form-control" id="na" rows="2" wire:model="f.avis"></textarea>
      <label class="form-label mt-3" for="nr">Retour à l’étudiant</label><textarea class="form-control" id="nr" rows="3" wire:model="f.retour"></textarea>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="noter" wire:confirm="Publier la note ? L’étudiant la reçoit et elle ne se modifie plus.">Publier la note</button></x-slot:footer></x-modal>
  @elseif ($fenetre === 'dossier' && $cibleDossier)
    <x-modal :title="$cibleDossier['s']->user->name" icon="fa-award" size="modal-lg">
      @include('livewire.gestion._conditions', ['b' => $cibleDossier])
      <h3 class="h6 mt-4">Professionnalisme, seuil 70</h3><p class="small muted">On note ce qui s’observe. Assiduité et délais sont proposés d’après les relevés.</p>@include('livewire.gestion._grille', ['bareme' => $R::PROFESSIONNALISME, 'champ' => 'notes'])
      <h3 class="h6 mt-4">Portfolio, seuil 70</h3>@include('livewire.gestion._grille', ['bareme' => $R::PORTFOLIO, 'champ' => 'perso'])
      <div class="mt-4"><label class="form-label" for="nt">Note des TP et évaluations, sur 100</label><input class="form-control @error('f.note_tp') is-invalid @enderror" style="max-width:160px" type="number" min="0" max="100" id="nt" wire:model="f.note_tp" placeholder="{{ $cibleDossier['notes']['tp'] ?? '' }}">@error('f.note_tp')<div class="invalid-feedback">{{ $message }}</div>@enderror<div class="form-text">Vide : note calculée d’après les projets validés et les quiz.</div></div>
      <label class="form-label mt-3" for="pl">Plan d’action, visible par l’étudiant</label><textarea class="form-control" id="pl" rows="2" wire:model="f.plan"></textarea>
      <button class="btn btn-primary mt-3" wire:click="enregistrerDossier">Enregistrer les notes</button>
      @can('admin.certificats')
        <h3 class="h6 mt-4 pt-3 border-top">Décision du conseil</h3>
        <div class="d-flex flex-wrap gap-3">@foreach ($R::DECISIONS as $k => [$l])<div class="form-check"><input class="form-check-input" type="radio" id="dc{{ $k }}" value="{{ $k }}" wire:model="f.decision"><label class="form-check-label" for="dc{{ $k }}">{{ $l }}</label></div>@endforeach</div>
        @error('f.decision')<div class="small text-danger">{{ $message }}</div>@enderror @error('decision')<div class="small text-danger" role="alert">{{ $message }}</div>@enderror
        <label class="form-label mt-2" for="mo">Motif, envoyé à l’étudiant</label><textarea class="form-control" id="mo" rows="2" wire:model="f.motif"></textarea>@error('motif')<div class="small text-danger">{{ $message }}</div>@enderror
        <button class="btn btn-ghost mt-3" wire:click="decider" wire:confirm="Enregistrer cette décision et prévenir l’étudiant ?"><i class="fa-solid fa-gavel"></i>Enregistrer la décision</button>
      @endcan
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Fermer</button></x-slot:footer></x-modal>
  @endif
</div>
