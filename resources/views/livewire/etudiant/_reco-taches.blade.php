{{-- Tâches données par le responsable, rangées par ce qu'elles demandent à l'étudiant. --}}
@php($libres = $p->tasks->whereIn('status', ['a_faire', 'en_cours']))
@php($groupes = [
  'À reprendre' => $libres->filter(fn ($t) => filled($t->manager_comment)),
  'À faire' => $libres->filter(fn ($t) => blank($t->manager_comment)),
  'En attente de confirmation' => $p->tasks->where('status', 'a_confirmer'),
  'Terminées' => $p->tasks->where('status', 'termine')->sortByDesc('confirmed_at'),
])
<div class="rk-grille">
  <div class="stack">
    <x-panel title="Mes tâches" :sub="$p->tasksDone().' terminée'.($p->tasksDone() > 1 ? 's' : '').' sur '.$p->tasks->count()">
      @if ($p->tasks->isEmpty())
        <p class="muted mb-0">{{ $co ? ($co->manager_name ?: 'Votre responsable').' ne vous a pas encore donné de tâche. Écrivez-lui pour vous présenter.' : 'Aucune tâche pour ce RECO 60.' }}</p>
      @endif
      @foreach ($groupes as $titre => $liste)
        @continue($liste->isEmpty())
        @if ($titre === 'Terminées')<details class="rk-gr rk-fini" wire:key="gr-fini" @if ($liste->count() === $p->tasks->count()) open @endif><summary>Terminées <span class="rk-n">{{ $liste->count() }}</span></summary>@else<section class="rk-gr" wire:key="gr-{{ \Illuminate\Support\Str::slug($titre) }}"><h3>{{ $titre }} <span class="rk-n">{{ $liste->count() }}</span></h3>@endif
        @foreach ($liste as $t)
          <article class="rk-tache {{ $t->isLate() ? 'is-late' : '' }} {{ $titre === 'À reprendre' ? 'is-redo' : '' }}" wire:key="rt{{ $t->id }}">
            <div class="rk-th"><h4>{{ $t->title }}</h4>@if ($t->isLate())<x-pill tone="bad">En retard</x-pill>@elseif ($t->status === 'en_cours' && $titre !== 'À reprendre')<x-pill tone="info">En cours</x-pill>@elseif ($t->rating)<x-etoiles :note="$t->rating" />@endif</div>
            @if ($meta = collect([$t->due_on ? 'Pour le '.$t->due_on->translatedFormat('l j F') : null, $t->page?->label(), $t->status === 'a_confirmer' && $t->submitted_at ? 'Rendu '.$t->submitted_at->diffForHumans() : null])->filter()->implode(' · '))<p class="small muted mb-0">{{ $meta }}</p>@endif
            <x-texte :v="$t->details" class="small mt-2" />
            @if ($t->manager_comment)<div class="rk-com"><b>{{ $co?->manager_name ?: 'Responsable' }}</b><x-texte :v="$t->manager_comment" /></div>@endif
            @if ($actif && $libres->contains('id', $t->id))
              <div class="d-flex flex-wrap gap-2 mt-3"><button type="button" class="btn btn-primary btn-sm" wire:click="ouvrirTache({{ $t->id }})"><i class="fa-solid fa-paper-plane"></i>Rendre mon travail</button>@if ($t->status === 'a_faire')<button type="button" class="btn btn-ghost btn-sm" wire:click="commencer({{ $t->id }})">Commencer</button>@endif</div>
            @elseif ($actif && $co && $t->status === 'a_confirmer')
              <a class="btn btn-quiet btn-sm mt-2" target="_blank" rel="noopener" href="{{ $co->whatsapp('Bonjour '.$co->manager_name.', j\'ai terminé : « '.$t->title.' ». Pouvez-vous le confirmer dans votre espace RECO 60 ? Merci. '.$s->user->name) }}"><i class="fa-brands fa-whatsapp"></i>Prévenir mon responsable</a>
            @endif
          </article>
        @endforeach
        @if ($titre === 'Terminées')</details>@else</section>@endif
      @endforeach
    </x-panel>
  </div>
  <div class="stack">
    @if ($co?->pages->isNotEmpty())
      <x-panel title="Pages à gérer">
        @foreach ($co->pages as $pg)
          <div class="rk-page" wire:key="rp{{ $pg->id }}">
            <div class="min-w-0"><b>@if ($pg->url)<a href="{{ $pg->url }}" target="_blank" rel="noopener">{{ $pg->name }}</a>@else{{ $pg->name }}@endif</b>
              <div class="small muted">{{ $pg->platform }}@if ($pg->followers_now !== null) · {{ number_format($pg->followers_now, 0, ',', ' ') }} abonnés @elseif ($pg->followers_start !== null) · {{ number_format($pg->followers_start, 0, ',', ' ') }} au départ @endif @if ($pg->gain() !== null)<b class="{{ $pg->gain() >= 0 ? 'rk-plus' : '' }}">({{ $pg->gain() >= 0 ? '+' : '−' }}{{ number_format(abs($pg->gain()), 0, ',', ' ') }})</b>@endif</div></div>
            @if ($actif)<form wire:submit="enregistrerAbonnes({{ $pg->id }})"><input type="number" inputmode="numeric" min="0" class="form-control form-control-sm @error('abonnes.'.$pg->id) is-invalid @enderror" placeholder="Abonnés aujourd'hui" aria-label="Nombre d'abonnés de {{ $pg->name }} aujourd'hui" wire:model="abonnes.{{ $pg->id }}"><button class="btn btn-ghost btn-sm" type="submit">Enregistrer</button></form>@error('abonnes.'.$pg->id)<p class="small text-danger mb-0" role="alert">{{ $message }}</p>@enderror @endif
          </div>
        @endforeach
      </x-panel>
    @endif
    <x-panel title="Étapes du projet" :sub="$p->stepsDone().' sur '.count($p->steps)">
      <ol class="reco-steps">
        @foreach ($p->steps as $i => $st)
          @php($fait = ! empty($st['done']))
          <li class="{{ $fait ? 'done' : '' }}">
            @if ($actif)<button type="button" class="rs-n border-0" wire:click="basculerEtape({{ $i }})" aria-pressed="{{ $fait ? 'true' : 'false' }}" aria-label="{{ $st['t'] }} : marquer comme {{ $fait ? 'à faire' : 'faite' }}">@if ($fait)<i class="fa-solid fa-check"></i>@else{{ $i + 1 }}@endif</button>
            @else<span class="rs-n">@if ($fait)<i class="fa-solid fa-check"></i>@else{{ $i + 1 }}@endif</span>@endif
            <div><b class="small">{{ $st['t'] }}</b><div class="small muted">{{ $st['d'] }}</div></div>
          </li>
        @endforeach
      </ol>
    </x-panel>
  </div>
</div>
