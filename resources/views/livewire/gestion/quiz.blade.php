<div>
  <ul class="nav nav-tabs mb-3">
    <li class="nav-item"><button class="nav-link {{ $vue === 'quiz' ? 'active' : '' }}" wire:click="$set('vue','quiz')">Les quiz</button></li>
    <li class="nav-item"><button class="nav-link {{ $vue === 'resultats' ? 'active' : '' }}" wire:click="$set('vue','resultats')">Résultats des étudiants</button></li>
  </ul>
  <div class="filters-row mb-3">
    @if ($vue === 'resultats')<label class="search-field mb-0" style="min-width:240px"><i class="fa-solid fa-magnifying-glass"></i><input class="form-control" style="background:var(--surface)" placeholder="Nom ou matricule…" wire:model.live.debounce.300ms="cherche" aria-label="Rechercher un étudiant"></label>
      <select class="form-select" wire:model.live="resultat" aria-label="Résultat"><option value="">Tous les résultats</option><option value="reussi">Tout réussi</option><option value="arepasser">Au moins un quiz non réussi</option></select>@endif
    @if ($formations->count() > 1)<select class="form-select" wire:model.live="formation" aria-label="Formation"><option value="">Toutes les formations</option>@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select>@endif
    <button class="btn btn-primary d-sm-none" wire:click="creer"><i class="fa-solid fa-plus"></i>Nouveau quiz</button>
  </div>
  @if ($vue === 'resultats')
    @forelse ($resultats as $g)
      <div class="d-flex flex-wrap align-items-center gap-2 mb-2 {{ ! $loop->first ? 'mt-4' : '' }}"><x-fchip :code="$g['f']->code" /><h3 class="h6 fw-sb mb-0">{{ $g['f']->short_name }}</h3><span class="small muted">{{ $g['passes']->count() }} étudiant{{ $g['passes']->count() > 1 ? 's ont' : ' a' }} répondu</span></div>
      <div class="panel tbl" wire:loading.class="wire-loading" wire:target="cherche,resultat,formation"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Étudiant</th><th>Notes obtenues</th><th class="text-end">Moyenne</th><th>Dernier passage</th></tr></thead><tbody>
        @forelse ($g['passes'] as $r)
          <tr wire:key="res-{{ $g['f']->id }}-{{ $r['s']->id }}"><td style="min-width:270px"><x-etudiant-cellule :s="$r['s']" /></td>
            <td style="min-width:300px"><ul class="qz-notes">@foreach ($r['notes'] as $n)<li><a href="{{ gestion_route('quiz.editeur', $n['quiz']) }}" wire:navigate>{{ $n['quiz']->title }}</a><x-pill :tone="$n['reussi'] ? 'ok' : 'bad'" :nodot="true">{{ $n['percent'] }} %</x-pill><small>{{ $n['score'] }}/{{ $n['total'] }} points, {{ $n['reussi'] ? 'réussi' : 'non réussi' }}{{ $n['fois'] > 1 ? ', '.$n['fois'].' passages' : '' }}</small></li>@endforeach</ul>
              @if ($r['notes']->count() < $g['n'])<div class="small muted">{{ $g['n'] - $r['notes']->count() }} quiz pas encore passé{{ $g['n'] - $r['notes']->count() > 1 ? 's' : '' }}</div>@endif</td>
            <td class="text-end"><b class="qz-moy">{{ $r['moyenne'] }} %</b></td>
            <td class="small text-nowrap">{{ $r['dernier']?->translatedFormat('j M Y à H\hi') }}</td></tr>
        @empty
          <tr><td colspan="4"><x-empty title="Aucun étudiant ici" :text="$cherche || $resultat ? 'Effacez la recherche ou le filtre.' : 'Les notes apparaîtront dès le premier quiz terminé.'" /></td></tr>
        @endforelse
      </tbody></table></div></div>
      @if ($g['attente']->isNotEmpty())
        <details class="rj-pli" wire:ignore.self><summary><span><b>{{ $g['attente']->count() }} étudiant{{ $g['attente']->count() > 1 ? 's n’ont' : ' n’a' }} encore répondu à aucun quiz</b></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></summary>
          <div class="qz-att">@foreach ($g['attente'] as $r)<x-etudiant-cellule :s="$r['s']" />@endforeach</div></details>
      @endif
    @empty
      <div class="panel tbl"><x-empty title="Aucun résultat" text="Publiez un quiz : les notes des étudiants s’afficheront ici, formation par formation." /></div>
    @endforelse
  @else
  @forelse ($groupes as $g)
    <div class="d-flex align-items-center gap-2 mb-2 {{ ! $loop->first ? 'mt-4' : '' }}"><x-fchip :code="$g['f']->code" /><h3 class="h6 fw-sb mb-0">{{ $g['f']->short_name }}</h3><span class="small muted">{{ $g['items']->count() }} quiz</span></div>
    <div class="panel tbl"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Quiz</th><th class="text-end">Questions</th><th>Paramètres</th><th class="text-end">Passages</th><th class="text-end">Moyenne</th><th>Statut</th><th></th></tr></thead><tbody>
      @foreach ($g['items'] as $q)
        <tr><td><span class="fw-sb">{{ $q->title }}</span>@if ($q->required) <x-pill tone="info" nodot>Obligatoire</x-pill>@endif</td>
          <td class="text-end">{{ $q->questions_count }}</td><td class="small">{{ $q->duration_min }} min · {{ $q->attempts_allowed }} tentative(s) · {{ $q->pass_percent }} %</td>
          <td class="text-end">{{ $q->passages }}</td><td class="text-end">{{ $q->moyenne !== null ? round($q->moyenne).' %' : '—' }}</td>
          <td>@if ($q->published)<x-pill :tone="$q->isOpen() ? 'ok' : 'mute'">{{ $q->isOpen() ? 'Ouvert' : 'Fermé' }}</x-pill>@else<x-pill class="text-white">Brouillon</x-pill>@endif</td>
          <td class="table-actions"><a class="btn btn-ghost btn-sm" href="{{ gestion_route('quiz.editeur', $q) }}" wire:navigate>Ouvrir</a>
            <button class="btn btn-quiet btn-sm" wire:click="supprimer({{ $q->id }})" wire:confirm="SUPPRIMER le quiz « {{ $q->title }} » ? Ses {{ $q->questions_count }} question(s) et {{ $q->passages }} passage(s) enregistré(s) seront effacés. Cette action est irréversible." title="Supprimer le quiz" aria-label="Supprimer le quiz"><i class="fa-solid fa-trash text-danger"></i></button></td></tr>
      @endforeach
    </tbody></table></div></div>
  @empty
    <div class="panel tbl"><x-empty title="Aucun quiz" text="Créez un quiz pour vérifier les acquis à la fin d'un module." /></div>
  @endforelse
  @endif
  @if ($form)
    <x-modal title="Nouveau quiz" icon="fa-list-check">
      <div class="row g-3">
        <div class="col-12"><label class="form-label">Formation</label><select class="form-select" wire:model="q.formation_id">@foreach ($formations as $f)<option value="{{ $f->id }}">{{ $f->short_name }}</option>@endforeach</select></div>
        <div class="col-12"><label class="form-label">Titre</label><input class="form-control @error('q.title') is-invalid @enderror" wire:model="q.title" placeholder="Ex. : QCM — Photoshop">@error('q.title')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12"><label class="form-label">Consignes</label><textarea class="form-control" rows="2" wire:model="q.description"></textarea></div>
        <div class="col-4"><label class="form-label">Durée (min)</label><input type="number" class="form-control" wire:model="q.duration_min"></div>
        <div class="col-4"><label class="form-label">Tentatives</label><input type="number" class="form-control" wire:model="q.attempts_allowed"></div>
        <div class="col-4"><label class="form-label">Réussite (%)</label><input type="number" class="form-control" wire:model="q.pass_percent"></div>
        <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" id="qr" wire:model="q.required"><label class="form-check-label" for="qr">Obligatoire pour le certificat</label></div></div>
      </div>
      <x-slot:footer><button class="btn btn-ghost" wire:click="closeModal">Annuler</button><button class="btn btn-primary" wire:click="enregistrer">Créer et ajouter les questions</button></x-slot:footer>
    </x-modal>
  @endif
</div>
