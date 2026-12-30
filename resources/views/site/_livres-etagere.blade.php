{{-- Étagère de l'accueil : tranches rangées, le livre choisi pivote et montre sa couverture. Sans JavaScript, toutes les couvertures restent visibles. --}}
@php($css = 'assets/site/css/livres.css') @php($js = 'assets/site/js/livres.js')
@push('styles')<link rel="stylesheet" href="/{{ $css }}?v={{ filemtime(public_path($css)) }}">
@endpush
@push('scripts')<script src="/{{ $js }}?v={{ filemtime(public_path($js)) }}" defer></script>
@endpush
<section class="etag" id="librairie" style="{{ \App\Support\DecorLivre::style($livres->first()) }}">
  <div class="container">
    <div class="etag-tete"><h2 class="title">Nos livres, à lire dès aujourd’hui.</h2><a href="/livres" class="etag-tous">Voir tous les livres</a></div>
    <div class="etag-in">
      <div class="vitr-fiches">
        @foreach ($livres->values() as $i => $r)
          <div class="vitr-fiche {{ $i ? '' : 'on' }}" data-fiche="{{ $i }}" @if ($i) inert @endif>
            <h3 class="vitr-titre">{{ $r->title }}</h3>
            @if ($s = \App\Support\PresentationLivre::lire($r)['sousTitre'])<p class="vitr-sous">{{ $s }}</p>@endif
            <p class="etag-info">{{ $r->pages ? $r->pages.' pages, livre' : 'Livre' }} {{ $r->formatsVendus() }}</p>
            <div class="vitr-act"><a class="btn btn-evc btn-lg" href="{{ $r->lienPublic() }}">Découvrir ce livre</a><b>{{ $r->prixAffiche(true) }}</b></div>
          </div>
        @endforeach
      </div>
      <div class="etag-rang" id="etagere">
        @foreach ($livres->values() as $i => $r)
          <a class="etag-livre" href="{{ $r->lienPublic() }}" data-i="{{ $i }}" style="{{ \App\Support\DecorLivre::style($r) }}" aria-label="{{ $r->title }}, {{ $r->prixAffiche(true) }}">@include('site._livre-volume')</a>
        @endforeach
      </div>
    </div>
  </div>
</section>
