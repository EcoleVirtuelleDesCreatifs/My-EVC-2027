@php($co = $p->company)
@php($actif = $p->status === 'en_cours')
@php($auj = $p->attendances->first(fn ($a) => $a->day->isToday()))
<div class="u-grid u-2-1 align-items-start mb-4">
  <div class="stack">
    @if ($actif)
      <section class="panel"><div class="panel-b d-flex flex-wrap align-items-center justify-content-between gap-3">
        @if ($p->started_on->isFuture())<div><b>Votre RECO 60 commence le {{ $p->started_on->translatedFormat('j F Y') }}</b><div class="small muted">Le pointage s'ouvrira ce jour-là.</div></div>
        @elseif ($auj)<div><b>{{ $auj->checked_at ? 'Journée pointée à '.$auj->checked_at->format('H:i') : 'Journée notée par votre responsable' }}</b><div class="small muted">{{ $p->daysPresent() }} jour(s) de présence confirmé(s)</div></div><x-pill :tone="$auj->confirmed_at ? $auj->statusTone() : 'warn'">{{ $auj->confirmed_at ? $auj->statusLabel() : 'À confirmer' }}</x-pill>
        @else<div><b>{{ ucfirst(now()->translatedFormat('l j F')) }}</b><div class="small muted">{{ $p->daysPresent() }} jour(s) de présence confirmé(s)</div></div><button class="btn btn-primary" wire:click="pointer" wire:loading.attr="disabled"><i class="fa-solid fa-fingerprint"></i>Pointer ma journée</button>@endif
      </div></section>
    @endif
    <x-panel title="Mes tâches" :sub="$p->tasksDone().' terminée(s) sur '.$p->tasks->count()">
      @forelse ($p->tasks->sortBy(fn ($t) => $t->status === 'termine') as $t)
        <div class="reco-task" wire:key="rt{{ $t->id }}">
          <div class="rt-h"><div class="rt-t">{{ $t->title }}</div><x-pill :tone="$t->statusTone()">{{ $t->statusLabel() }}</x-pill></div>
          <div class="small muted">{{ collect([$t->page?->label(), $t->due_on ? 'Pour le '.$t->due_on->translatedFormat('j F') : null])->filter()->implode(' · ') }}@if ($t->isLate())<span class="reco-alert">En retard</span>@endif</div>
          @if ($t->details)<div class="small mt-1" style="white-space:pre-line">{{ $t->details }}</div>@endif
          @if ($t->manager_comment)<div class="rt-note"><b>À reprendre :</b> {{ $t->manager_comment }}</div>@endif
          @if ($actif && in_array($t->status, ['a_faire', 'en_cours'], true))
            <div class="d-flex flex-wrap gap-2 mt-2">@if ($t->status === 'a_faire')<button class="btn btn-ghost btn-sm" wire:click="commencer({{ $t->id }})">Commencer</button>@endif<button class="btn btn-primary btn-sm" wire:click="ouvrirTache({{ $t->id }})"><i class="fa-solid fa-paper-plane"></i>Rendre mon travail</button></div>
          @elseif ($actif && $t->status === 'a_confirmer')
            <a class="btn btn-quiet btn-sm mt-2" target="_blank" rel="noopener" href="{{ $co->whatsapp('Bonjour '.$co->manager_name.', j\'ai terminé : « '.$t->title.' ». Pouvez-vous le confirmer dans votre espace RECO 60 ? Merci. '.$s->user->name) }}"><i class="fa-brands fa-whatsapp"></i>Prévenir mon responsable</a>
          @endif
        </div>
      @empty
        <p class="small muted mb-0">Votre responsable ne vous a pas encore donné de tâche. Contactez-le pour vous présenter.</p>
      @endforelse
    </x-panel>
  </div>
  <div class="stack">
    <x-panel title="Mon entreprise">
      <b>{{ $co->name }}</b><div class="small muted mb-3">{{ collect([$co->sector, $co->city])->filter()->implode(' · ') }}</div>
      <div class="small">Responsable</div><b>{{ $co->manager_name }}</b>@if ($co->manager_role)<div class="small muted">{{ $co->manager_role }}</div>@endif
      <a class="btn btn-ghost btn-sm mt-2" href="{{ $co->whatsapp() }}" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp"></i>{{ $co->manager_phone }}</a>
      @if ($co->need)<p class="small mt-3 mb-0" style="white-space:pre-line"><b>Besoin :</b> {{ $co->need }}</p>@endif
      @if ($co->objectives)<p class="small mt-2 mb-0" style="white-space:pre-line"><b>Objectifs :</b> {{ $co->objectives }}</p>@endif
    </x-panel>
    @if ($co->pages->isNotEmpty())
      <x-panel title="Pages à gérer">
        @foreach ($co->pages as $pg)
          <div class="reco-page" wire:key="rp{{ $pg->id }}"><div><b>@if ($pg->url)<a href="{{ $pg->url }}" target="_blank" rel="noopener">{{ $pg->name }}</a>@else{{ $pg->name }}@endif</b><div class="small muted">{{ $pg->platform }}@if ($pg->followers_now !== null) · {{ number_format($pg->followers_now, 0, ',', ' ') }} abonnés @elseif ($pg->followers_start !== null) · {{ number_format($pg->followers_start, 0, ',', ' ') }} au départ @endif @if ($pg->gain() !== null)<b>({{ $pg->gain() >= 0 ? '+' : '−' }}{{ number_format(abs($pg->gain()), 0, ',', ' ') }})</b>@endif</div></div>
            @if ($actif)<form class="d-flex gap-1" wire:submit="enregistrerAbonnes({{ $pg->id }})"><input type="number" min="0" class="form-control form-control-sm @error('abonnes.'.$pg->id) is-invalid @enderror" style="width:104px" placeholder="Abonnés" aria-label="Nombre d'abonnés de {{ $pg->name }}" wire:model="abonnes.{{ $pg->id }}"><button class="btn btn-ghost btn-sm" type="submit" aria-label="Enregistrer"><i class="fa-solid fa-check"></i></button></form>@endif</div>
        @endforeach
      </x-panel>
    @endif
  </div>
</div>
