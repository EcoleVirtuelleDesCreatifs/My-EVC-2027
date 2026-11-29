@extends('layouts.site')
@section('title', 'Actualités · EVC — École Virtuelle des Créatifs')
@section('description', "Rentrées, cérémonies, partenariats, événements et projets : suivez la vie de l'École Virtuelle des Créatifs et de ses apprenants.")
@section('page', 'actualites')

@section('content')
<header class="page-head">
  <div class="bg"><img decoding="async" src="/assets/site/img/caravane.jpg" alt="" aria-hidden="true"></div>
  <div class="container">
    <nav class="crumb" aria-label="Fil d'Ariane"><a href="/">Accueil</a><span>/</span><span>Actualités</span></nav>
    <h1 class="mb-3 reveal">Les actualités <span>de l'EVC</span></h1>
    <p class="mb-0 reveal d1">Rentrées, cérémonies, partenariats, événements et projets : suivez la vie de l'école et de ses apprenants.</p>
  </div>
</header>
<section class="section">
  <div class="container">
    @if ($featured)
      <article class="nw-feat reveal">
        <a href="{{ route('site.actualite', $featured) }}" class="nw-feat-media"><img loading="lazy" decoding="async" src="{{ $featured->cover }}" alt="{{ $featured->title }}"></a>
        <div class="nw-feat-body">
          <div class="nw-meta"><span class="nw-cat">{{ $featured->category }}</span><span>{{ $featured->label }}</span></div>
          <h2><a href="{{ route('site.actualite', $featured) }}">{{ $featured->title }}</a></h2>
          <p>{{ $featured->excerpt }}</p>
          <a href="{{ route('site.actualite', $featured) }}" class="btn btn-navy">Lire l'article</a>
        </div>
      </article>
    @endif
    @if ($categories->count() > 1)
      <div class="filter-bar nw-filter mt-5 reveal">
        <a class="{{ $category ? '' : 'active' }}" href="{{ route('site.actualites') }}">Toutes</a>
        @foreach ($categories as $cat)<a class="{{ $category === $cat ? 'active' : '' }}" href="{{ route('site.actualites', ['category' => $cat]) }}">{{ $cat }}</a>@endforeach
      </div>
    @endif
    <div class="row g-4 {{ $categories->count() > 1 ? '' : 'mt-4' }}" id="nwGrid">
      @forelse ($news as $n)
        <div class="col-md-6 col-lg-4 nw-col reveal" data-cat="{{ $n->category }}">@include('site.news._card')</div>
      @empty
        @unless ($featured)<p class="text-muted-evc">Les premières actualités arrivent bientôt.</p>@endunless
      @endforelse
    </div>
    @if ($news->hasPages())
      <nav class="nw-pager mt-5" aria-label="Pages des actualités">
        @if ($news->onFirstPage())
          <span class="pg disabled" aria-disabled="true">← Précédent</span>
        @else
          <a class="pg" href="{{ $news->previousPageUrl() }}" rel="prev">← Précédent</a>
        @endif
        @foreach ($news->getUrlRange(max(1, $news->currentPage() - 2), min($news->lastPage(), $news->currentPage() + 2)) as $p => $url)
          <a class="pg {{ $p === $news->currentPage() ? 'active' : '' }}" href="{{ $url }}" @if ($p === $news->currentPage()) aria-current="page" @endif>{{ $p }}</a>
        @endforeach
        <span class="pg-total d-none d-sm-inline">Page {{ $news->currentPage() }} / {{ $news->lastPage() }}</span>
        @if ($news->hasMorePages())
          <a class="pg" href="{{ $news->nextPageUrl() }}" rel="next">Suivant →</a>
        @else
          <span class="pg disabled" aria-disabled="true">Suivant →</span>
        @endif
      </nav>
    @endif
  </div>
</section>
@include('site.news._cta')
@endsection
