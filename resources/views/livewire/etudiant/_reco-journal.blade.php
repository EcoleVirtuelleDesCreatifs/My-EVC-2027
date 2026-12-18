{{-- Journal regroupé par semaine du projet, et indicateurs choisis par l'étudiant. --}}
@php($semaines = $p->entries->groupBy(fn ($en) => intdiv((int) $p->started_on->copy()->startOfDay()->diffInDays($en->entry_date), 7) + 1))
@php($h = fn ($n) => (rtrim(rtrim(number_format($n, 1, ',', ' '), '0'), ',') ?: '0').' h')
<div class="rk-grille">
  <x-panel title="Journal d'activités" :sub="$p->entries->count().' activité'.($p->entries->count() > 1 ? 's' : '')">
    <x-slot:tools>@if ($actif)<button type="button" class="btn btn-primary btn-sm" wire:click="ouvrirJournal"><i class="fa-solid fa-plus"></i>Ajouter une activité</button>@endif</x-slot:tools>
    @forelse ($semaines as $n => $liste)
      <section class="rk-gr" wire:key="sem-{{ $n }}"><h3>Semaine {{ $n }} <span class="muted fw-normal">{{ $h($liste->sum('hours')) }}</span></h3>
        @foreach ($liste as $en)
          <article class="rk-act" wire:key="act-{{ $en->id }}">
            <time datetime="{{ $en->entry_date->toDateString() }}"><b>{{ $en->entry_date->format('d') }}</b>{{ $en->entry_date->translatedFormat('M') }}</time>
            <div class="min-w-0"><div class="rk-th"><h4>{{ $en->action }}</h4>@if ($en->confirmed_at)<x-pill tone="ok">Confirmé</x-pill>@endif</div>
              <p class="small muted mb-0">{{ ucfirst($en->entry_date->translatedFormat('l')) }} · {{ $h($en->hours) }}</p>
              <x-texte :v="$en->result" class="small mt-1" />
              @if ($en->file_path || $en->link)<div class="d-flex flex-wrap gap-2 mt-2">
                @if ($en->file_path)<a class="file-chip" href="{{ route('fichier.reco', $en) }}"><i class="fa-solid fa-paperclip"></i>{{ $en->file_name }}</a>@endif
                @if ($en->link)<a class="file-chip" href="{{ $en->link }}" target="_blank" rel="noopener"><i class="fa-solid fa-link"></i>{{ \Illuminate\Support\Str::limit(preg_replace('#^https?://(www\.)?#', '', $en->link), 34) }}</a>@endif
              </div>@endif
              @if ($en->feedback)<div class="rk-com"><b>{{ $en->feedbackAuthor?->name }}</b><div>{{ $en->feedback }}</div></div>@endif
            </div>
          </article>
        @endforeach
      </section>
    @empty
      <p class="muted mb-0">Notez chaque action menée et son résultat, avec une preuve : capture, fichier ou lien. Ce journal servira à écrire votre rapport final.</p>
    @endforelse
  </x-panel>
  <x-panel title="Mes indicateurs">
    <x-slot:tools>@if ($actif)<button type="button" class="btn btn-ghost btn-sm" wire:click="ouvrirKpi"><i class="fa-solid fa-pen"></i>{{ $p->kpis ? 'Modifier' : 'Ajouter' }}</button>@endif</x-slot:tools>
    @if ($p->kpis)<dl class="rk-kpi">@foreach ($p->kpis as $k)<div><dt>{{ $k['l'] }}</dt><dd>{{ $k['v'] }}</dd></div>@endforeach</dl>
    @else<p class="small muted mb-0">Choisissez les chiffres à suivre : portée, messages reçus, commandes, livrables…</p>@endif
  </x-panel>
</div>
