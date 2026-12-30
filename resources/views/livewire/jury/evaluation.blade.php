@php($R = \App\Support\Excellence::class)
@php($g = $e->groupe)
<div class="invit">
  @if ($e->rendu_at)
    <x-panel><x-empty title="Merci, votre évaluation est enregistrée" text="L’École Virtuelle des Créatifs délibère, puis communique le résultat aux étudiants. Vous pouvez fermer cette page." /></x-panel>
  @elseif ($e->decline_at)
    <x-panel><x-empty title="Votre désistement est enregistré" text="Merci de nous avoir prévenus. L’équipe confie le projet à un autre membre du jury." /></x-panel>
  @elseif (! $e->ouverte())
    <x-panel><x-empty title="Cette évaluation est close" text="La délibération a déjà eu lieu. Merci pour votre disponibilité." /></x-panel>
  @else
    <section class="invit-hero"><span>Bonjour {{ $e->membre->nom }}</span><h1>{{ $g->projet ?: $g->nom }}</h1>
      <p>{{ $g->nom }}, {{ $g->formation->name }}. Évaluation à huis clos, à rendre avant le {{ $g->jury_due_at->translatedFormat('l j F à H\hi') }}.</p></section>
    @if (! $e->recu_at)
      <x-panel title="Confirmer la réception"><p>Confirmez que vous avez bien reçu ce projet. Le brief, les fichiers et la grille de notation s’affichent ensuite.</p>
        <button class="btn btn-primary btn-lg" wire:click="confirmer" wire:loading.attr="disabled">J’ai reçu le projet, commencer</button></x-panel>
    @else
      <div class="stack">
        <x-panel title="Le projet">
          @if ($g->brief)<h3 class="h6">Brief donné aux étudiants</h3><p class="exc-pre">{{ $g->brief }}</p>@endif
          @if ($g->message)<h3 class="h6">Argumentation du groupe</h3><p class="exc-pre">{{ $g->message }}</p>@endif
          <div class="d-flex flex-wrap gap-2">@if ($g->path)<a class="btn btn-primary" href="{{ $e->lien('jury.fichier') }}"><i class="fa-solid fa-download"></i>Télécharger le projet</a>@endif @if ($g->lien)<a class="btn btn-ghost" href="{{ $g->lien }}" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-link"></i>Ouvrir le lien du projet</a>@endif</div>
        </x-panel>
        <x-panel title="Votre évaluation">
          <h3 class="h6">Le projet, sur 100</h3>@include('livewire.gestion._grille', ['bareme' => $R::STUDIO, 'champ' => 'notes'])
          <h3 class="h6 mt-4">La part de chaque étudiant, sur 100</h3>
          @foreach ($g->membres as $m)<div class="exc-part"><label for="pp{{ $m->id }}"><b>{{ $m->student->user->name }}</b><span class="small muted exc-pre">{{ $m->part ?: 'Part non décrite par l’étudiant' }}</span></label><div><input class="form-control @error('perso.'.$m->id) is-invalid @enderror" type="number" inputmode="numeric" min="0" max="100" id="pp{{ $m->id }}" wire:model="perso.{{ $m->id }}">@error('perso.'.$m->id)<div class="invalid-feedback">{{ $message }}</div>@enderror</div></div>@endforeach
          <h3 class="h6 mt-4">Ce projet peut-il être montré au public ?</h3><p class="small muted">Cochez chaque point que vous jugez conforme.</p>
          @foreach ($R::CONTROLES as $k => [$l, $d])<div class="form-check"><input class="form-check-input" type="checkbox" id="ct{{ $k }}" wire:model="controles.{{ $k }}"><label class="form-check-label" for="ct{{ $k }}"><b>{{ $l }}</b> <span class="muted">{{ $d }}</span></label></div>@endforeach
          <label class="form-label mt-4" for="av">Votre avis</label><textarea class="form-control" id="av" rows="4" wire:model="avis" placeholder="Points forts et axes de progrès"></textarea><div class="form-text">Il peut être transmis au groupe, sans votre nom.</div>
          <button class="btn btn-primary btn-lg mt-4" wire:click="envoyer" wire:confirm="Envoyer votre évaluation ? Elle ne sera plus modifiable." wire:loading.attr="disabled">Envoyer mon évaluation</button>
        </x-panel>
      </div>
    @endif
    @if (! $desistement)<button class="btn btn-quiet mt-3" wire:click="$set('desistement', true)">Je ne peux pas évaluer ce projet</button>
    @else<x-panel title="Se désister" class="mt-3"><label class="form-label" for="mo">Motif <span class="small muted">(facultatif, par exemple un lien avec un étudiant)</span></label><input class="form-control mb-3" id="mo" maxlength="300" wire:model="motif"><button class="btn btn-ghost" wire:click="decliner">Confirmer mon désistement</button></x-panel>@endif
  @endif
</div>
