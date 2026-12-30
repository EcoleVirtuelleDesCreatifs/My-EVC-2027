@extends('layouts.site')
@section('title', 'Librairie : livres numériques · EVC — École Virtuelle des Créatifs')
@section('description', 'Livres PDF sur le logo, le design graphique, le social media, WhatsApp Business, l’IA, la bureautique et l’orientation. Paiement en ligne en FCFA.')
@section('page', 'livre')
@php($css = 'assets/site/css/livres.css')
@push('styles')<link rel="stylesheet" href="/{{ $css }}?v={{ filemtime(public_path($css)) }}">
@endpush

@section('content')
@if ($livres->isNotEmpty())
<section class="vitr" id="scene" style="{{ \App\Support\DecorLivre::style($livres->first()) }}" aria-label="Livres en vitrine">
  <div class="container vitr-in">
    <div class="vitr-txt">
      <h1>La librairie de l’EVC</h1>
      <div class="vitr-fiches">
        @foreach ($livres->values() as $i => $r)
          <div class="vitr-fiche {{ $i ? '' : 'on' }}" data-fiche="{{ $i }}" @if ($i) inert @endif>
            <p class="vitr-titre">{{ $r->title }}</p>
            @if ($s = \App\Support\PresentationLivre::lire($r)['sousTitre'])<p class="vitr-sous">{{ $s }}</p>@endif
            <div class="vitr-act"><a class="btn btn-evc btn-lg" href="{{ $r->lienPublic() }}" data-livre="{{ $r->id }}">Découvrir ce livre</a><b>{{ $r->prixAffiche(true) }}</b></div>
          </div>
        @endforeach
      </div>
    </div>
    <div class="vitr-piste" id="piste" tabindex="-1">
      @foreach ($livres->values() as $i => $r)
        <a class="vitr-livre" href="{{ $r->lienPublic() }}" data-i="{{ $i }}" data-livre="{{ $r->id }}" style="{{ \App\Support\DecorLivre::style($r) }}" aria-label="{{ $r->title }}, {{ $r->prixAffiche(true) }}">@include('site._livre-volume', ['nom' => 'livre-'.$r->id, 'principale' => $i < 3])</a>
      @endforeach
    </div>
    @if ($livres->count() > 1)
    <div class="vitr-nav" id="vitr-nav" hidden>
      <button type="button" class="vitr-fl" data-pas="-1" aria-label="Livre précédent"><svg class="ico"><use href="#i-left"/></svg></button>
      <div class="vitr-dos">@foreach ($livres->values() as $i => $r)<button type="button" data-aller="{{ $i }}" style="{{ \App\Support\DecorLivre::style($r) }}" aria-label="Voir {{ $r->title }}"></button>@endforeach</div>
      <button type="button" class="vitr-fl" data-pas="1" aria-label="Livre suivant"><svg class="ico"><use href="#i-right"/></svg></button>
    </div>
    @endif
  </div>
</section>

<section class="ls">
  <div class="container">
    <div class="ls-tete">
      <h2>{{ $rayon ? $rayons[$rayon][0] : 'Tous les livres' }}</h2>
      @if (count($rayons) > 1)
        <nav class="filter-bar" aria-label="Rayons de la librairie">
          <a class="{{ $rayon ? '' : 'active' }}" href="{{ route('livres') }}">Tous</a>
          @foreach ($rayons as $k => $c)<a class="{{ $rayon === $k ? 'active' : '' }}" href="{{ route('livres', ['rayon' => $k]) }}">{{ $c[0] }}</a>@endforeach
        </nav>
      @endif
    </div>
    <ol class="ls-liste">
      @foreach ($livres as $r)
        <li class="ls-ligne" style="{{ \App\Support\DecorLivre::style($r) }}">
          <span class="ls-couv">@include('site._livre-couverture')</span>
          <div class="ls-txt"><h3><a href="{{ $r->lienPublic() }}" data-livre="{{ $r->id }}">{{ $r->title }}</a></h3>
            <p>{{ $r->seo_description ?: $r->description }}</p></div>
          <p class="ls-info">{{ $r->pages ? $r->pages.' pages, livre' : 'Livre' }} {{ $r->formatsVendus() }}</p>
          <b class="ls-prix">{{ $r->prixAffiche(true) }}</b>
        </li>
      @endforeach
    </ol>
  </div>
</section>

<section class="ls-aide">
  <div class="container">
    <h2>Acheter un livre, mode d’emploi</h2>
    <div class="accordion faq" id="faqLivres">
      @foreach ([
        ['Faut-il un compte pour acheter un livre ?', 'Non. Indiquez votre nom et votre e-mail, puis payez en ligne sur la page sécurisée de XPaye.'],
        ['Comment vais-je recevoir mon livre ?', 'Version numérique : vous la téléchargez dès que le paiement est confirmé, et le lien vous est envoyé par e-mail. Livre imprimé : il est livré à l’adresse indiquée ou retiré sur place, et vous suivez votre commande en ligne.'],
        ['Dans quel format sont les livres ?', 'La page de chaque livre indique les formats proposés : numérique, imprimé ou les deux. Chaque format a son prix ; la livraison du livre imprimé dépend de la zone choisie.'],
        ['J’ai perdu le lien de mon livre, que faire ?', 'Revenez sur la page du livre et saisissez l’e-mail utilisé pour l’achat : votre lien vous est renvoyé, sans nouveau paiement.'],
      ] as $i => [$q, $a])
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button {{ $i ? 'collapsed' : '' }}" type="button" data-bs-toggle="collapse" data-bs-target="#fl{{ $i }}" aria-expanded="{{ $i ? 'false' : 'true' }}">{{ $q }}</button></h3><div id="fl{{ $i }}" class="accordion-collapse collapse {{ $i ? '' : 'show' }}" data-bs-parent="#faqLivres"><div class="accordion-body">{{ $a }}</div></div></div>
      @endforeach
    </div>
  </div>
</section>
@else
<section class="section">
  <div class="container text-center"><h1>La librairie de l’EVC</h1><p class="text-muted-evc mb-0">Aucun livre n’est en vente pour le moment. <a href="/actualites">Suivez nos actualités</a> pour connaître les prochaines parutions.</p></div>
</section>
@endif
@endsection
@php($js = 'assets/site/js/livres.js')
@push('scripts')<script src="/{{ $js }}?v={{ filemtime(public_path($js)) }}" defer></script>
@endpush
