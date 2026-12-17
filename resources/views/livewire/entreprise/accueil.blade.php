<div>
  @if (! $p)
    <x-panel><x-empty title="Votre étudiant arrive bientôt" text="L'École Virtuelle des Créatifs vous préviendra dès qu'un étudiant vous sera attribué. En attendant, présentez votre entreprise : il commencera plus vite."><a class="btn btn-primary mt-3" href="{{ route('entreprise.fiche') }}" wire:navigate>{{ $co->completude() < 100 ? 'Compléter ma fiche ('.$co->completude().' %)' : 'Voir ma fiche' }}</a></x-empty></x-panel>
  @else
    @php($actif = $p->status === 'en_cours')
    <section class="panel mb-4"><div class="panel-b">
      <h2 class="h4 mb-1">{{ $p->student->user->name }}</h2>
      <p class="muted mb-3">Il ou elle travaille avec vous pendant 60 jours. Donnez des tâches, puis confirmez ce qui a été fait.</p>
      <div class="d-flex flex-wrap align-items-center gap-4">
        <div class="reco-day"><b>Jour {{ $p->day() }}</b><span>/ 60</span></div>
        <div class="flex-grow-1" style="min-width:200px"><div class="small muted mb-1">Du {{ $p->started_on->translatedFormat('j F') }} au {{ $p->endsOn()->translatedFormat('j F Y') }}</div><x-bar :pct="$p->day() / 60 * 100" tone="cor" /></div>
        <div class="small"><b>{{ $p->tasksDone() }} / {{ $p->tasks->count() }}</b> tâches terminées<br><b>{{ $p->daysPresent() }}</b> jours de présence confirmés</div>
      </div>
    </div></section>

    @if ($co->article?->enLigne())<div class="alert-strip as-ok mb-4"><i class="fa-solid fa-newspaper"></i><span>Votre entreprise est présentée sur le site de l'école. <a href="{{ route('site.actualite', $co->article) }}" target="_blank" rel="noopener">Lire l'article</a></span></div>@endif
    @if ($co->completude() < 100)<div class="alert-strip as-info mb-4"><i class="fa-solid fa-building"></i><span>Votre fiche est remplie à {{ $co->completude() }} %. Il manque : {{ implode(', ', $co->manquants()) }}. <a href="{{ route('entreprise.fiche') }}" wire:navigate>Compléter ma fiche</a></span></div>@endif
    @if ($p->status === 'rendu')
      <div class="alert-strip {{ $p->manager_confirmed_at ? 'as-ok' : 'as-warn' }} mb-4"><i class="fa-solid fa-star"></i><span>@if ($p->manager_confirmed_at)Votre évaluation finale est transmise : <b>{{ $p->bilan('final')?->note() ?? $p->manager_appreciation }}</b>. @else{{ $p->student->user->name }} a rendu son rapport final. Votre évaluation compte pour son certificat. <a href="{{ route('entreprise.evaluation') }}" wire:navigate>Noter maintenant</a>@endif</span></div>
    @endif

    @php($attente = $p->tasks->where('status', 'a_confirmer'))
    @if ($attente->isNotEmpty())
      <x-panel title="Travail à confirmer" :sub="$attente->count()" class="mb-4">
        @foreach ($attente as $t)
          <div class="reco-task" wire:key="c{{ $t->id }}">
            <div class="rt-h"><div class="rt-t">{{ $t->title }}</div><span class="small muted">Rendu {{ $t->submitted_at->diffForHumans() }}</span></div>
            <div class="rt-note">{{ $t->student_note }}</div>
            <div class="d-flex flex-wrap gap-2 mt-2">@if ($t->link)<a class="file-chip" href="{{ $t->link }}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-link"></i>Voir le travail</a>@endif @if ($t->file_path)<a class="file-chip" href="{{ route('fichier.reco.tache', $t) }}"><i class="fa-solid fa-paperclip"></i>{{ $t->file_name }}</a>@endif</div>
            <div class="d-flex flex-wrap gap-2 mt-3"><button class="btn btn-primary" wire:click="ouvrirConfirmation({{ $t->id }})"><i class="fa-solid fa-check"></i>Confirmer et noter</button>@if ($actif)<button class="btn btn-ghost" wire:click="demanderReprise({{ $t->id }})">À reprendre</button>@endif</div>
          </div>
        @endforeach
      </x-panel>
    @endif

    <div class="u-grid u-2-1 align-items-start">
      <div class="stack">
        <x-panel title="Tâches">
          <x-slot:tools>@if ($actif)<button class="btn btn-primary btn-sm" wire:click="nouvelleTache"><i class="fa-solid fa-plus"></i>Donner une tâche</button>@endif</x-slot:tools>
          @forelse ($p->tasks->where('status', '!=', 'a_confirmer') as $t)
            <div class="reco-task" wire:key="t{{ $t->id }}">
              <div class="rt-h"><div class="rt-t">{{ $t->title }}</div><x-pill :tone="$t->statusTone()">{{ $t->statusLabel() }}</x-pill></div>
              <div class="small muted">{{ collect([$t->page?->label(), $t->due_on ? 'Pour le '.$t->due_on->translatedFormat('j F') : null])->filter()->implode(' · ') }}@if ($t->isLate())<span class="reco-alert">En retard</span>@endif</div>
              @if ($t->details)<div class="small mt-1" style="white-space:pre-line">{{ $t->details }}</div>@endif
              @if ($t->rating)<x-etoiles :note="$t->rating" />@endif
              @if ($t->manager_comment)<div class="rt-note"><b>{{ $t->status === 'termine' ? 'Votre commentaire' : 'À reprendre' }} :</b> {{ $t->manager_comment }}</div>@endif
              @if ($actif && $t->status !== 'termine')<div class="d-flex flex-wrap gap-2 mt-2"><button class="btn btn-quiet btn-sm" wire:click="modifierTache({{ $t->id }})">Modifier</button>@if ($t->status === 'a_faire')<button class="btn btn-quiet btn-sm text-danger" wire:click="supprimerTache({{ $t->id }})" wire:confirm="Supprimer cette tâche ?">Supprimer</button>@endif</div>@endif
            </div>
          @empty
            <p class="muted mb-0">{{ $attente->isEmpty() ? 'Aucune tâche pour le moment. Commencez par confier la première.' : 'Aucune autre tâche.' }}</p>
          @endforelse
        </x-panel>
        @if ($p->entries->isNotEmpty())
          <x-panel title="Journal de l'étudiant" :sub="$p->entries->count().' activité(s)'">
            @foreach ($p->entries as $en)
              <div class="reco-task" wire:key="e{{ $en->id }}"><div class="rt-h"><div class="rt-t">{{ $en->action }}</div>@if ($en->confirmed_at)<x-pill tone="ok">Confirmé</x-pill>@else<button class="btn btn-ghost btn-sm" wire:click="confirmerActivite({{ $en->id }})">Confirmer</button>@endif</div>
                <div class="small muted">{{ $en->entry_date->translatedFormat('l j F') }}</div>@if ($en->result)<div class="small">{{ $en->result }}</div>@endif
                @if ($en->link || $en->file_path)<div class="d-flex flex-wrap gap-2 mt-1">@if ($en->link)<a class="file-chip" href="{{ $en->link }}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-link"></i>Lien</a>@endif @if ($en->file_path)<a class="file-chip" href="{{ route('fichier.reco', $en) }}"><i class="fa-solid fa-paperclip"></i>{{ $en->file_name }}</a>@endif</div>@endif</div>
            @endforeach
          </x-panel>
        @endif
      </div>
      <div class="stack">
        <x-panel title="Présences">
          @php($aVoir = $p->attendances->whereNull('confirmed_at'))
          @if ($aVoir->count() > 1)<button class="btn btn-primary btn-sm mb-2" wire:click="confirmerTousLesJours" wire:confirm="Confirmer les {{ $aVoir->count() }} jours en attente ?"><i class="fa-solid fa-check-double"></i>Tout confirmer</button>@endif
          @foreach ($aVoir as $a)
            <div class="reco-day-row" wire:key="a{{ $a->id }}"><div><b>{{ ucfirst($a->day->translatedFormat('l j F')) }}</b><div class="small muted">@if ($a->checked_at)Pointé à {{ $a->checked_at->format('H:i') }}@endif</div></div>
              <div class="d-flex flex-wrap gap-1"><button class="btn btn-primary btn-sm" wire:click="confirmerJour({{ $a->id }}, 'present')">Présent</button><button class="btn btn-ghost btn-sm" wire:click="confirmerJour({{ $a->id }}, 'retard')">Retard</button><button class="btn btn-ghost btn-sm" wire:click="confirmerJour({{ $a->id }}, 'absent')">Absent</button></div></div>
          @endforeach
          @foreach ($p->attendances->whereNotNull('confirmed_at')->take(7) as $a)
            <div class="reco-day-row" wire:key="a{{ $a->id }}"><span>{{ ucfirst($a->day->translatedFormat('l j F')) }}</span><x-pill :tone="$a->statusTone()">{{ $a->statusLabel() }}</x-pill></div>
          @endforeach
          @if ($p->attendances->isEmpty())<p class="small muted">L'étudiant n'a pas encore pointé.</p>@endif
          @if ($actif)
            <details class="small mt-3"><summary>Noter ou corriger un jour</summary>
              <div class="d-flex flex-wrap gap-2 mt-2"><input type="date" class="form-control form-control-sm @error('jour.day') is-invalid @enderror" style="width:auto" wire:model="jour.day" aria-label="Jour"><select class="form-select form-select-sm" style="width:auto" wire:model="jour.status" aria-label="Présence">@foreach (\App\Models\RecoAttendance::STATUSES as $k => [$l])<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><button class="btn btn-ghost btn-sm" wire:click="noterJour">Enregistrer</button></div>@error('jour.day')<div class="text-danger mt-1">{{ $message }}</div>@enderror
            </details>
          @endif
        </x-panel>
        @if ($co->pages->isNotEmpty())
          <x-panel title="Vos pages">@foreach ($co->pages as $pg)<div class="reco-page"><div><b>{{ $pg->name }}</b><div class="small muted">{{ $pg->platform }}</div></div><div class="small text-end">{{ $pg->followers_now !== null ? number_format($pg->followers_now, 0, ',', ' ').' abonnés' : '' }}@if ($pg->gain() !== null)<br><b>{{ $pg->gain() >= 0 ? '+' : '−' }}{{ number_format(abs($pg->gain()), 0, ',', ' ') }}</b> depuis le début @endif</div></div>@endforeach</x-panel>
        @endif
      </div>
    </div>

    @if ($edition !== null)
      <x-modal :title="$edition ? 'Modifier la tâche' : 'Donner une tâche'" icon="fa-list-check">
        <label class="form-label" for="ta-t">Que doit faire l'étudiant ?</label>
        <input id="ta-t" class="form-control @error('t.title') is-invalid @enderror" wire:model="t.title" list="ta-idees" placeholder="Ex. : Publier l'offre du week-end">@error('t.title')<div class="invalid-feedback">{{ $message }}</div>@enderror
        @if ($p->formation->code === 'CM')<datalist id="ta-idees">@foreach (['Faire l\'audit de la page', 'Préparer le calendrier éditorial de la semaine', 'Publier une offre', 'Créer les visuels', 'Monter une vidéo courte', 'Répondre aux messages et commentaires', 'Présenter les statistiques du mois'] as $i)<option value="{{ $i }}"></option>@endforeach</datalist>@endif
        <label class="form-label mt-3" for="ta-d">Précisions <span class="small muted">(facultatif)</span></label><textarea id="ta-d" rows="3" class="form-control" wire:model="t.details"></textarea>
        <div class="row g-3 mt-0">
          @if ($co->pages->isNotEmpty())<div class="col-sm-7"><label class="form-label" for="ta-p">Page concernée</label><select id="ta-p" class="form-select" wire:model="t.reco_page_id"><option value="">Aucune en particulier</option>@foreach ($co->pages as $pg)<option value="{{ $pg->id }}">{{ $pg->label() }}</option>@endforeach</select></div>@endif
          <div class="col-sm-5"><label class="form-label" for="ta-e">À faire pour le</label><input id="ta-e" type="date" class="form-control @error('t.due_on') is-invalid @enderror" wire:model="t.due_on">@error('t.due_on')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        </div>
        <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrerTache" wire:loading.attr="disabled" wire:target="enregistrerTache">{{ $edition ? 'Enregistrer' : 'Envoyer à l\'étudiant' }}</button></x-slot:footer>
      </x-modal>
    @endif
    @if ($confirmation)
      <x-modal title="Confirmer le travail" icon="fa-check">
        <p class="fw-bold mb-3">{{ $p->tasks->firstWhere('id', $confirmation)?->title }}</p>
        <div class="mb-3"><span class="form-label d-block">Votre note <span class="small muted">(facultative)</span></span><x-etoiles-choix champ="note" :valeur="$note" libelle="Note de la tâche" /></div>
        <label class="form-label" for="cf-r">Commentaire <span class="small muted">(facultatif)</span></label><textarea id="cf-r" rows="3" class="form-control" wire:model="remarque"></textarea>
        <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="confirmerTache" wire:loading.attr="disabled" wire:target="confirmerTache">Confirmer</button></x-slot:footer>
      </x-modal>
    @endif
    @if ($reprise)
      <x-modal title="Renvoyer la tâche" icon="fa-rotate-left">
        <label class="form-label" for="re-r">Que faut-il corriger ?</label><textarea id="re-r" rows="4" class="form-control @error('remarque') is-invalid @enderror" wire:model="remarque"></textarea>@error('remarque')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="renvoyer">Renvoyer à l'étudiant</button></x-slot:footer>
      </x-modal>
    @endif
  @endif
</div>
