@extends('layouts.site')
@section('title', $r->title.' · EVC — École Virtuelle des Créatifs')
@section('description', $r->description ?: 'Livre numérique de l’École Virtuelle des Créatifs, à acheter en ligne.')
@section('page', 'livre')
@section('og_image', $apercu)
@section('og_image_carte', '1')

@php($css = 'assets/site/css/livres.css')
@push('styles')<link rel="stylesheet" href="/{{ $css }}?v={{ filemtime(public_path($css)) }}">
@endpush

@section('content')
<div class="fl" style="{{ \App\Support\DecorLivre::style($r) }}">
<header class="fl-tete">
  <div class="container fl-tete-in">
    <div class="fl-titre">
      <a class="fl-retour" href="/livres"><svg class="ico"><use href="#i-left"/></svg>Tous les livres</a>
      <h1>{{ $r->title }}</h1>
      @if ($p['sousTitre'])<p class="fl-sous">{{ $p['sousTitre'] }}</p>@endif
      @if ($r->author)<p class="fl-auteur">Un livre de {{ $r->author }}</p>@endif
      <div class="fl-act"><a href="#acheter" class="btn btn-evc btn-lg">Acheter ce livre</a><b>{{ $r->prixAffiche(true) }}</b></div>
      <dl class="fl-faits">
        @if ($r->pages)<div><dt>Longueur</dt><dd>{{ $r->pages }} pages</dd></div>@endif
        <div><dt>Format</dt><dd>{{ ucfirst($r->formatsVendus()) }}</dd></div>
        @if ($r->numerique() && $r->size)<div><dt>Fichier</dt><dd>{{ $r->format }}, {{ $r->size }}</dd></div>@endif
      </dl>
    </div>
    <div class="fl-scene" id="objet">@include('site._livre-volume', ['nom' => 'livre-'.$r->id, 'principale' => true])</div>
  </div>
</header>

<section class="fl-corps">
  <div class="container fl-grille">
    <div class="fl-texte">
      {!! $p['texte'] !!}
      @if ($p['fiche'])<dl class="fl-fiche">@foreach ($p['fiche'] as $k => $v)<div><dt>{{ $k }}</dt><dd>{{ $v }}</dd></div>@endforeach</dl>@endif
    </div>
    <div class="fl-achat form-evc lv-achat" id="acheter">
        <h2>Acheter ce livre</h2>
        @if (session('livre_renvoye'))
          <div class="alert alert-success mb-0" role="status">Ce livre a déjà été payé avec cet e-mail. Nous venons d’y renvoyer votre lien de téléchargement : vous n’avez rien à payer.</div>
        @elseif (! $grille)
          <p class="mb-0">Ce livre est épuisé pour le moment. Revenez bientôt ou <a href="/contact">écrivez-nous</a>.</p>
        @elseif (! $ouvert)
          <p class="mb-3">Le paiement en ligne n’est pas disponible pour le moment.</p>
          <a href="https://wa.me/{{ \App\Models\Setting::get('whatsapp_ci') }}?text={{ rawurlencode('Bonjour, je souhaite acheter le livre « '.$r->title.' ».') }}" target="_blank" rel="noopener" class="btn btn-wa d-inline-flex align-items-center gap-2"><svg class="ico"><use href="#i-wa"/></svg> Écrire à l’EVC</a>
        @else
          <form method="post" action="{{ route('livre.acheter', $r) }}">
            @csrf
            @error('xpaye')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            <div class="mb-3"><label class="form-label" for="lv-nom">Nom complet</label><input class="form-control @error('nom') is-invalid @enderror" id="lv-nom" name="nom" value="{{ old('nom') }}" maxlength="120" autocomplete="name" required>@error('nom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="mb-3"><label class="form-label" for="lv-mail">E-mail</label><input class="form-control @error('email') is-invalid @enderror" id="lv-mail" type="email" name="email" value="{{ old('email') }}" maxlength="150" autocomplete="email" aria-describedby="lv-aide" required>@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
              <p class="small text-muted-evc mt-2 mb-0" id="lv-aide">Votre confirmation et votre reçu sont envoyés à cette adresse.</p></div>
            @include('site._livre-commande')
            <p class="small text-muted-evc mt-3 mb-0">Le paiement se fait sur la page sécurisée de XPaye. <a href="/confidentialite">Confidentialité</a></p>
          </form>
        @endif
        @if (auth()->user()?->student)<p class="small mt-3 mb-0">Vous êtes étudiant à l’EVC ? <a href="{{ route('etudiant.bibliotheque', ['livre' => $r->id]) }}">Achetez ce livre depuis votre bibliothèque</a>, au prix étudiant.</p>@endif
    </div>
  </div>
</section>
@if ($ouvert && $grille)<div class="fl-barre" id="barre" hidden><b>{{ $r->prixAffiche(true) }}</b><a href="#acheter" class="btn btn-evc">Acheter</a></div>@endif
</div>
@include('site._livres-lies', ['livres' => $autres, 'titre' => 'À lire aussi'])
@endsection
@php($js = 'assets/site/js/livres.js')
@push('scripts')<script src="/{{ $js }}?v={{ filemtime(public_path($js)) }}" defer></script>
@endpush
