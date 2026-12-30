@extends('layouts.site')
@section('title', $r->title.' · EVC — École Virtuelle des Créatifs')
@section('description', $r->description ?: 'Livre numérique de l’École Virtuelle des Créatifs, à acheter en ligne.')
@section('page', 'livre')
@section('og_image', $apercu)
@section('og_image_carte', '1')

@section('content')
<section class="section livre-vente">
  <div class="container">
    <nav class="lv-fil" aria-label="Fil d’Ariane"><a href="/livres">Librairie</a><span aria-hidden="true">/</span><span>{{ $r->title }}</span></nav>
    <div class="lv-grille">
      <div class="lv-couv">
        @include('site._livre-couverture', ['principale' => true])
      </div>
      <div>
        <span class="kicker">Livre numérique</span>
        <h1 class="title">{{ $r->title }}</h1>
        <p class="lv-prix">{{ fcfa($r->prixPublic()) }}</p>
        <a href="#acheter" class="btn btn-evc d-md-none mb-3">Acheter ce livre</a>
        <p class="text-muted-evc">{{ collect([$r->format, $r->size, $r->compatible])->filter()->implode(' · ') }}@if ($r->pages) · {{ $r->pages }} pages @endif</p>
        @if ($r->author)<p class="mb-3">Par <b>{{ $r->author }}</b></p>@endif
        <div class="lv-texte">{!! $texte !!}</div>
      </div>
      <div class="form-panel form-evc lv-achat" id="acheter">
        <h2>Acheter ce livre</h2>
        @if (session('livre_renvoye'))
          <div class="alert alert-success mb-0" role="status">Ce livre a déjà été payé avec cet e-mail. Nous venons d’y renvoyer votre lien de téléchargement : vous n’avez rien à payer.</div>
        @elseif (! $ouvert)
          <p class="mb-3">Le paiement en ligne n’est pas disponible pour le moment.</p>
          <a href="https://wa.me/{{ \App\Models\Setting::get('whatsapp_ci') }}?text={{ rawurlencode('Bonjour, je souhaite acheter le livre « '.$r->title.' ».') }}" target="_blank" rel="noopener" class="btn btn-wa d-inline-flex align-items-center gap-2"><svg class="ico"><use href="#i-wa"/></svg> Écrire à l’EVC</a>
        @else
          <form method="post" action="{{ route('livre.acheter', $r) }}">
            @csrf
            @error('xpaye')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
            <div class="mb-3"><label class="form-label" for="lv-nom">Nom complet</label><input class="form-control @error('nom') is-invalid @enderror" id="lv-nom" name="nom" value="{{ old('nom') }}" maxlength="120" autocomplete="name" required>@error('nom')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
            <div class="mb-3"><label class="form-label" for="lv-mail">E-mail</label><input class="form-control @error('email') is-invalid @enderror" id="lv-mail" type="email" name="email" value="{{ old('email') }}" maxlength="150" autocomplete="email" aria-describedby="lv-aide" required>@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
              <p class="small text-muted-evc mt-2 mb-0" id="lv-aide">Votre livre et votre reçu sont envoyés à cette adresse.</p></div>
            @if ($total > $r->prixPublic())
              <dl class="lv-total"><div><dt>Prix du livre</dt><dd>{{ fcfa($r->prixPublic()) }}</dd></div><div><dt>Frais de paiement en ligne</dt><dd>{{ fcfa($total - $r->prixPublic()) }}</dd></div><div><dt>Total à payer</dt><dd>{{ fcfa($total) }}</dd></div></dl>
            @endif
            <button class="btn btn-evc btn-lg w-100" type="submit">Payer {{ fcfa($total) }}</button>
            <p class="small text-muted-evc mt-3 mb-0">Le paiement se fait sur la page sécurisée de XPaye. <a href="/confidentialite">Confidentialité</a></p>
          </form>
        @endif
        @if (auth()->user()?->student)<p class="small mt-3 mb-0">Vous êtes étudiant à l’EVC ? <a href="{{ route('etudiant.bibliotheque', ['livre' => $r->id]) }}">Achetez ce livre depuis votre bibliothèque</a>, au prix étudiant.</p>@endif
      </div>
    </div>
  </div>
</section>
@include('site._livres-lies', ['livres' => $autres, 'titre' => 'À lire aussi'])
@endsection
