@extends('layouts.site')
@section('title', 'Librairie : livres numériques · EVC — École Virtuelle des Créatifs')
@section('description', 'Livres PDF sur le logo, le design graphique, le social media, WhatsApp Business, l’IA, la bureautique et l’orientation. Paiement en ligne en FCFA.')
@section('page', 'livre')

@section('content')
<header class="page-head">
  <div class="bg"><img decoding="async" src="/assets/site/img/classe-large.jpg" alt="" aria-hidden="true"></div>
  <div class="container">
    <nav class="crumb" aria-label="Fil d’Ariane"><a href="/">Accueil</a><span>/</span><span>Librairie</span></nav>
    <h1 class="mb-3">La librairie <span>de l’EVC</span></h1>
    <p class="mb-0">Livres de design graphique, de marketing digital, d’intelligence artificielle et d’orientation. Choisissez un livre, payez en ligne sans créer de compte et recevez-le par e-mail{{ $livres->contains->papier() ? ', ou imprimé à l’adresse de votre choix selon les titres' : ' dès que le paiement est confirmé' }}.</p>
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
@if ($livres->isNotEmpty())
<section class="section bg-cream">
  <div class="container"><div class="row g-5">
    <div class="col-lg-4"><h2 class="title">Acheter un livre, <span class="hl">mode d’emploi</span></h2></div>
    <div class="col-lg-8"><div class="accordion faq" id="faqLivres">
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#fl0" aria-expanded="true">Faut-il un compte pour acheter un livre ?</button></h3><div id="fl0" class="accordion-collapse collapse show" data-bs-parent="#faqLivres"><div class="accordion-body">Non. Indiquez votre nom et votre e-mail, puis payez en ligne sur la page sécurisée de XPaye.</div></div></div>
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#fl1" aria-expanded="false">Comment vais-je recevoir mon livre ?</button></h3><div id="fl1" class="accordion-collapse collapse" data-bs-parent="#faqLivres"><div class="accordion-body">Version numérique : vous la téléchargez dès que le paiement est confirmé, et le lien vous est envoyé par e-mail. Livre imprimé : il est livré à l’adresse indiquée ou retiré sur place, et vous suivez votre commande en ligne.</div></div></div>
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#fl2" aria-expanded="false">Dans quel format sont les livres ?</button></h3><div id="fl2" class="accordion-collapse collapse" data-bs-parent="#faqLivres"><div class="accordion-body">La page de chaque livre indique les formats proposés : numérique, imprimé ou les deux. Chaque format a son prix ; la livraison du livre imprimé dépend de la zone choisie.</div></div></div>
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#fl3" aria-expanded="false">J’ai perdu le lien de mon livre, que faire ?</button></h3><div id="fl3" class="accordion-collapse collapse" data-bs-parent="#faqLivres"><div class="accordion-body">Revenez sur la page du livre et saisissez l’e-mail utilisé pour l’achat : votre lien vous est renvoyé, sans nouveau paiement.</div></div></div>
    </div></div>
  </div></div>
</section>
@endif
@endsection
