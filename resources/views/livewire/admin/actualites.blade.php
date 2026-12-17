<div>
  <a class="btn btn-primary d-sm-none mb-3" href="{{ route('admin.actualite.nouvelle') }}" wire:navigate><i class="fa-solid fa-pen-nib"></i>Rédiger un article</a>
  @if ($tous->isNotEmpty())
    <div class="stat-grid mb-3">
      <x-kpi label="Lecteurs" :value="number_format($tous->sum('views'), 0, ',', ' ')" icon="fa-eye" tone="info" sub="toutes actualités confondues" />
      <x-kpi label="La plus lue" :value="number_format((int) $tous->max('views'), 0, ',', ' ')" icon="fa-fire" tone="cor" :sub="\Illuminate\Support\Str::limit($tous->sortByDesc('views')->first()->title, 48)" />
    </div>
    <div class="an-filtres">
      <div class="pe-tabs" role="group" aria-label="Filtrer les articles">
        @foreach ($groupes as $cle => [$nom, $liste])<button type="button" wire:click="$set('etat', '{{ $cle }}')" aria-pressed="{{ $etat === $cle ? 'true' : 'false' }}">{{ $nom }} <span class="muted">{{ $liste->count() }}</span></button>@endforeach
      </div>
      <input type="search" class="form-control" wire:model.live.debounce.300ms="q" placeholder="Rechercher un article" aria-label="Rechercher un article">
    </div>
  @endif
  <x-panel :p0="true">
    @forelse ($items as $x)
      <div class="row-item" wire:key="article-{{ $x->id }}">
        @if ($x->cover)<img src="{{ $x->cover }}" alt="" class="an-vignette" loading="lazy">@else<span class="an-vignette"><i class="fa-solid fa-image" aria-hidden="true"></i></span>@endif
        <div class="ri-main"><div class="ri-t"><a class="an-titre" href="{{ route('admin.actualite.modifier', $x->id) }}" wire:navigate>{{ $x->title }}</a> @if ($x->featured)<x-pill tone="acc" nodot>À la une</x-pill>@endif @if (! $x->published_at)<x-pill tone="warn">Brouillon</x-pill>@elseif ($x->published_at->isFuture())<x-pill tone="info">Programmé</x-pill>@endif</div><div class="ri-s">{{ $x->category }} · {{ ! $x->published_at ? 'modifié le '.$x->updated_at?->translatedFormat('j M Y') : ($x->published_at->isFuture() ? 'paraîtra le '.$x->published_at->translatedFormat('j M Y à H:i') : 'publiée le '.$x->published_at->translatedFormat('j M Y')) }} @if ($x->newsletter_sent_at)· <i class="fa-solid fa-paper-plane"></i> newsletter envoyée le {{ $x->newsletter_sent_at->translatedFormat('j M Y') }}@endif</div></div>
        @if ($x->dejaParue())<span class="news-readers" title="Lecteurs uniques : une visite par personne et par session, robots et équipe exclus"><i class="fa-solid fa-eye"></i><b>{{ number_format($x->views, 0, ',', ' ') }}</b> lecteur{{ $x->views > 1 ? 's' : '' }}</span>@endif
        @if ($x->published_at && ! $x->published_at->isFuture())<a class="btn btn-quiet btn-sm btn-icon" href="{{ route('site.actualite', $x) }}" target="_blank" rel="noopener" aria-label="Voir sur le site"><i class="fa-solid fa-arrow-up-right-from-square"></i></a>@endif
        <a class="btn btn-quiet btn-sm btn-icon" href="{{ route('admin.actualite.modifier', $x->id) }}" wire:navigate aria-label="Modifier"><i class="fa-solid fa-pen"></i></a>
        <button class="btn btn-quiet btn-sm btn-icon" wire:click="supprimer({{ $x->id }})" wire:confirm="Supprimer cette actualité ?" aria-label="Supprimer"><i class="fa-solid fa-trash-can"></i></button>
      </div>
    @empty
      <div class="p-4"><x-empty :title="$tous->isEmpty() ? 'Aucune actualité' : 'Aucun article ne correspond'" /></div>
    @endforelse
  </x-panel>
</div>
