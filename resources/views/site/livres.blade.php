@extends('layouts.site')
@section('title', 'Librairie : livres numériques · EVC — École Virtuelle des Créatifs')
@section('description', 'Les livres numériques de l’École Virtuelle des Créatifs. Payez en ligne, sans compte, et recevez votre livre par e-mail.')
@section('page', 'livre')

@section('content')
<header class="page-head">
  <div class="bg"><img decoding="async" src="/assets/site/img/classe-large.jpg" alt="" aria-hidden="true"></div>
  <div class="container">
    <nav class="crumb" aria-label="Fil d’Ariane"><a href="/">Accueil</a><span>/</span><span>Librairie</span></nav>
    <h1 class="mb-3">La librairie <span>de l’EVC</span></h1>
    <p class="mb-0">Choisissez un livre, payez en ligne sans créer de compte et recevez-le par e-mail dès que le paiement est confirmé.</p>
  </div>
</header>
<section class="section">
  <div class="container">
    @if (count($rayons) > 1)
      <nav class="filter-bar mb-5" aria-label="Rayons de la librairie">
        <a class="{{ $rayon ? '' : 'active' }}" href="{{ route('livres') }}">Tous</a>
        @foreach ($rayons as $k => $c)<a class="{{ $rayon === $k ? 'active' : '' }}" href="{{ route('livres', ['rayon' => $k]) }}">{{ $c[0] }}</a>@endforeach
      </nav>
    @endif
    @if ($livres->isNotEmpty())
      <h2 class="visually-hidden">Livres en vente</h2>
      <div class="lv-rayon">@foreach ($livres as $r)@include('site._livre-carte')@endforeach</div>
    @else
      <p class="text-center text-muted-evc mb-0">Aucun livre n’est en vente pour le moment. <a href="/actualites">Suivez nos actualités</a> pour connaître les prochaines parutions.</p>
    @endif
  </div>
</section>
@endsection
