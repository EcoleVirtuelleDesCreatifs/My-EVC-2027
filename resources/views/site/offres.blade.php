@extends('layouts.site')
@section('title', "Offres d'emploi · EVC — École Virtuelle des Créatifs")
@section('description', "Emplois, stages et missions en design graphique, community management et bureautique, sélectionnés par l'EVC à Abidjan et à distance.")
@section('og_image', '/assets/site/img/ceremonie.jpg')
@section('page', 'offres')
@if ($offres->isEmpty())@section('noindex', '1')@endif

@section('content')
<header class="page-head">
  <div class="bg"><img decoding="async" src="/assets/site/img/galerie/certifies/003.jpg" alt="" aria-hidden="true"></div>
  <div class="container">
    <nav class="crumb" aria-label="Fil d'Ariane"><a href="/">Accueil</a><span>/</span><span>Offres d'emploi</span></nav>
    <h1 class="mb-3">Offres d'emploi, de stage <span>et de mission</span></h1>
    <p class="mb-0">L'équipe de l'EVC sélectionne ces offres pour ses étudiants, qui postulent depuis leur espace My EVC.</p>
    <div class="d-flex flex-wrap gap-3 mt-4"><a href="/myevc/connexion" class="btn btn-evc">Postuler dans My EVC</a><a href="/formations" class="btn btn-outline-light">Voir les formations</a></div>
  </div>
</header>
<section class="section">
  <div class="container">
    @if ($offres->isEmpty())
      <p class="lead-evc text-center mb-0">Aucune offre n'est ouverte pour le moment.</p>
    @else
      <h2 class="title mb-4">{{ $offres->count() }} offre{{ $offres->count() > 1 ? 's' : '' }} en cours</h2>
      <div class="row g-4">
        @foreach ($offres as $o)
          <div class="col-md-6 col-lg-4"><article class="card-evc">
            <h3 class="h5">{{ $o->title }}</h3>
            <p>{{ collect([$o->company, $o->location])->filter()->implode(' · ') }}</p>
            <p class="mt-2"><b>{{ $o->contract_type }}</b>{{ $o->salary ? ' · '.$o->salary : '' }}</p>
            <p class="mt-2">@if ($o->published_at)Publiée le {{ $o->published_at->translatedFormat('j F Y') }}@endif @if ($o->expires_on)<br>Jusqu'au {{ $o->expires_on->translatedFormat('j F Y') }}@endif</p>
          </article></div>
        @endforeach
      </div>
    @endif
  </div>
</section>
@endsection
