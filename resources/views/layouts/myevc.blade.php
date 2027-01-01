@php
  $u = auth()->user();
  $groups = \App\Support\Menu::groups($u);
  $current = request()->route()?->getName();
  $parents = ['etudiant.projet' => 'etudiant.projets', 'admin.candidature' => 'admin.candidatures', 'admin.convention' => 'admin.conventions', 'admin.etudiant' => 'admin.etudiants', 'admin.portfolio' => 'admin.portfolios', 'formateur.appel' => 'formateur.seances', 'admin.appel' => 'admin.seances',
    'etudiant.video' => 'etudiant.webtv', 'etudiant.quiz.passer' => 'etudiant.quiz', 'formateur.reco.fiche' => 'formateur.reco', 'admin.reco.fiche' => 'admin.reco', 'admin.reco.entreprises' => 'admin.reco',
    'formateur.quiz.editeur' => 'formateur.quiz', 'admin.quiz.editeur' => 'admin.quiz', 'admin.projet.nouveau' => 'admin.projets', 'admin.projet.modifier' => 'admin.projets',
    'admin.ressource.nouvelle' => 'admin.bibliotheque', 'admin.ressource.modifier' => 'admin.bibliotheque',
    'formateur.ressource.nouvelle' => 'formateur.bibliotheque', 'formateur.ressource.modifier' => 'formateur.bibliotheque'];
  $isOn = fn ($r) => $current === $r || ($parents[$current] ?? null) === $r;
  $unread = $u->unreadNotifications()->count();
  $unreadMessages = \App\Models\Conversation::unreadCount($u);
  $spaceName = ['etudiant' => 'Espace étudiant', 'formateur' => 'Espace formateur', 'entreprise' => 'Espace entreprise', 'admin' => 'Administration'][$u->space()];
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'MY EVC' }} · MY EVC</title>
<meta name="theme-color" content="#1E1B4B">
<link rel="icon" type="image/svg+xml" href="/assets/app/img/symbole-couleur.svg">
<link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css?v={{ filemtime(public_path('assets/vendor/bootstrap/bootstrap.min.css')) }}">
<link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css?v={{ filemtime(public_path('assets/vendor/fontawesome/css/all.min.css')) }}">
<link rel="stylesheet" href="/assets/app/css/tokens.css?v={{ filemtime(public_path('assets/app/css/tokens.css')) }}">
<link rel="stylesheet" href="/assets/app/css/app.css?v={{ filemtime(public_path('assets/app/css/app.css')) }}">
<link rel="stylesheet" href="/assets/app/css/complements.css?v={{ filemtime(public_path('assets/app/css/complements.css')) }}">
<link rel="stylesheet" href="/assets/app/css/bibliotheque.css?v={{ filemtime(public_path('assets/app/css/bibliotheque.css')) }}">
<link rel="stylesheet" href="{{ asset('assets/app/css/myevc.css') }}?v={{ filemtime(public_path('assets/app/css/myevc.css')) }}">
<script data-navigate-once>try{const t=localStorage.getItem('myevc-theme');if(t&&t!=='auto')document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js?v={{ filemtime(public_path('assets/vendor/bootstrap/bootstrap.bundle.min.js')) }}" data-navigate-once></script>
<script src="{{ asset('assets/app/js/myevc.js') }}?v={{ filemtime(public_path('assets/app/js/myevc.js')) }}" data-navigate-once></script>
</head>
<body>
<div class="app" x-data="{ unreadMessages: {{ $unreadMessages }}, unreadNotifications: {{ $unread }} }" x-on:menu-compteurs.window="unreadMessages = $event.detail.messages; unreadNotifications = $event.detail.notifications">
  <livewire:shared.menu-compteurs />
  <aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-label="Menu principal"><div class="side-inner">
    <div class="d-flex align-items-center">
      <a class="brand" href="{{ route($u->homeRoute()) }}" wire:navigate aria-label="MY EVC — accueil"><x-logo variant="symbole-negatif" class="logo-sym u-sym" /><x-logo variant="logotype-court-negatif" class="logo-type" /></a>
      <button type="button" class="btn-close btn-close-white ms-auto d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Fermer"></button>
    </div>
    <div class="space-tag">{{ $spaceName }}</div>
    <ul class="menu">
      @foreach ($groups as [$label, $items, $fold])
        @php($links = collect($items)->map(fn ($i) => ['r' => $i[0], 'l' => $i[1], 'ic' => $i[2], 'n' => $i[3] ?? 0, 'on' => $isOn($i[0])]))
        @if (! $fold)
          @foreach ($links as $i)
            <li><a href="{{ route($i['r']) }}" wire:navigate data-tip="{{ $i['l'] }}" class="{{ $i['on'] ? 'active' : '' }}" @if ($i['on']) aria-current="page" @endif><i class="fa-solid {{ $i['ic'] }}"></i><span>{{ $i['l'] }}</span><x-menu-count :route="$i['r']" :count="$i['n']" /></a></li>
          @endforeach
        @else
          @php($open = $links->contains('on', true))
          <li class="menu-fold"><details {{ $open ? 'open' : '' }}><summary class="menu-label"><span>{{ $label }}</span>@if (! $open && $links->sum('n'))<span class="count">{{ $links->sum('n') }}</span>@endif<i class="fa-solid fa-chevron-down chev"></i></summary>
            <ul class="menu sub">@foreach ($links as $i)<li><a href="{{ route($i['r']) }}" wire:navigate data-tip="{{ $i['l'] }}" class="{{ $i['on'] ? 'active' : '' }}"><i class="fa-solid {{ $i['ic'] }}"></i><span>{{ $i['l'] }}</span><x-menu-count :route="$i['r']" :count="$i['n']" /></a></li>@endforeach</ul></details></li>
        @endif
      @endforeach
    </ul>
    <div class="u-user">
      <a class="uu-top text-decoration-none" href="{{ route('myevc.profil') }}" wire:navigate title="Mon profil">
        <span class="ini">@if ($u->avatarUrl())<img src="{{ $u->avatarUrl() }}" alt="">@else{{ $u->initials() }}@endif</span>
        <span style="min-width:0"><b>{{ $u->name }}</b><small>{{ $u->space() === 'etudiant' ? $u->student?->matricule.' · '.$u->student?->formations->pluck('code')->implode(' + ') : $u->roleLabel() }}</small></span>
      </a>
      <div class="uu-act">
        <form method="POST" action="{{ route('logout') }}" class="d-inline">@csrf<button class="uu-out" type="submit"><i class="fa-solid fa-right-from-bracket"></i>Se déconnecter</button></form>
        <button class="uu-ic" type="button" data-theme-toggle title="Changer de thème" aria-label="Changer de thème"><i class="fa-solid fa-circle-half-stroke"></i></button>
      </div>
    </div>
  </div></aside>

  <div class="main">
    <header class="topbar">
      <button class="btn btn-quiet btn-icon d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Ouvrir le menu"><i class="fa-solid fa-bars"></i></button>
      <div class="crumb"><small>{!! $crumb ?? e($spaceName) !!}</small><h1>{{ $title ?? '' }}</h1></div>
      <div class="top-actions">
        <a class="btn btn-icon bell" href="{{ route('myevc.notifications') }}" wire:navigate aria-label="Notifications{{ $unread ? ' ('.$unread.' non lues)' : '' }}" x-bind:aria-label="'Notifications (' + unreadNotifications + ' non lues)'"><i class="fa-solid fa-bell"></i><x-menu-count route="myevc.notifications" :count="$unread" /></a>
        @isset($cta)<span class="d-none d-sm-inline-flex">{!! $cta !!}</span>@endisset
      </div>
    </header>
    <main class="content" id="view">
      @if (session('toast'))<div data-flash-toast="{{ session('toast') }}" hidden></div>@endif
      @if (\App\Support\LectureSeule::applies($u))
        <div class="ro-banner" role="status"><i class="fa-solid fa-lock"></i>
          <div><b>Formation terminée le {{ $u->student->accessEndsOn()?->translatedFormat('j F Y') }} — compte en lecture seule</b>
            <span>Vous consultez votre parcours, votre portfolio, vos paiements et votre certificat. Les projets, quiz, bibliothèque et outils de démarrage ne sont plus disponibles.@if (session('lecture_seule')) Cette rubrique est fermée.@endif</span></div>
          <a class="btn btn-primary btn-sm" href="{{ route('myevc.messagerie') }}" wire:navigate><i class="fa-solid fa-message"></i>Écrire à l’équipe</a>
        </div>
      @endif
      @if ($current === 'etudiant.accueil' && ($fin = $u->student?->accessEndsOn()) && ! $u->student->isReadOnly())
        @php($jours = (int) today()->diffInDays($fin->copy()->startOfDay()))
        <section class="fin-form {{ $jours <= 14 ? 'is-near' : '' }}" aria-label="Fin de votre formation"><i class="fa-solid fa-flag-checkered" aria-hidden="true"></i>
          <div><span>Fin de votre formation</span><b>{{ ($fin->day === 1 ? '1er' : $fin->day).' '.$fin->translatedFormat('F Y') }}</b></div>
          <strong>{{ match (true) { $jours === 0 => 'Aujourd’hui', $jours === 1 => 'Demain', default => 'Dans '.$jours.' jours' } }}</strong>
        </section>
      @endif
      @if ($u->space() === 'etudiant' && $current !== 'myevc.notifications')
        <livewire:etudiant.alertes />
      @endif
      {{ $slot }}
    </main>
  </div>

  <nav class="bottom-nav" aria-label="Navigation rapide">
    @foreach (\App\Support\Menu::bottom($u) as [$r, $l, $ic])
      <a href="{{ route($r) }}" wire:navigate class="{{ $isOn($r) ? 'on' : '' }}"><i class="fa-solid {{ $ic }}"></i><span class="lbl">{{ $l }}</span><x-menu-count :route="$r" :count="$r === 'myevc.messagerie' ? $unreadMessages : 0" /></a>
    @endforeach
    <button type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-label="Tout le menu"><i class="fa-solid fa-grip"></i><span class="lbl">Menu</span></button>
  </nav>
</div>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toasts" style="z-index:1100"></div>
</body>
</html>
