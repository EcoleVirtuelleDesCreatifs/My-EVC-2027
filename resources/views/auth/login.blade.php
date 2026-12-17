@extends('layouts.auth')
@section('title', 'Connexion')
@section('content')
<h2 class="l2-t">Connexion à votre espace</h2>
<p class="muted mb-4 d-none d-md-block">Étudiants, formateurs, entreprises partenaires et équipe administrative.</p>
@if (session('status'))<div class="alert alert-success small">{{ session('status') }}</div>@endif
<form method="POST" action="{{ route('login.attempt') }}" class="d-flex flex-column gap-3" novalidate>
  @csrf
  <div><label class="form-label" for="login">Adresse e-mail ou matricule</label>
    <input class="form-control @error('login') is-invalid @enderror" id="login" name="login" value="{{ old('login') }}" required autocomplete="username" autofocus placeholder="Votre adresse e-mail ou votre matricule">
    @error('login')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
  <div><div class="d-flex justify-content-between align-items-baseline"><label class="form-label" for="password">Mot de passe</label><a href="{{ route('password.request') }}" class="link-u small">Mot de passe oublié ?</a></div>
    <input class="form-control @error('password') is-invalid @enderror" type="password" id="password" name="password" required autocomplete="current-password">
    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
  <label class="d-flex gap-2 align-items-center small"><input class="form-check-input mt-0" type="checkbox" name="remember" value="1" checked>Rester connecté sur cet appareil</label>
  <button class="btn btn-primary btn-lg w-100" type="submit">Se connecter</button>
  <div class="divider-t">Nouveau à l'EVC ?</div>
  <a class="btn btn-ghost btn-lg w-100" href="/preinscription">Faire ma préinscription</a>
  <a class="small link-u text-center" href="{{ route('candidature.suivi') }}">Suivre ma candidature</a>
</form>
@endsection
