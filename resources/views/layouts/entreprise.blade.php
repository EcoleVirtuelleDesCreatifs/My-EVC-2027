<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ?? 'Invitation RECO 60' }} · {{ isset($programme) ? 'EVC' : 'RECO 60' }}</title>
<meta name="robots" content="noindex, nofollow">
<meta name="referrer" content="no-referrer">{{-- l'adresse contient le lien privé : elle ne doit pas partir vers les sites ouverts --}}
<meta name="theme-color" content="#1E1B4B">
<link rel="icon" type="image/svg+xml" href="/assets/app/img/symbole-couleur.svg">
@foreach (['vendor/bootstrap/bootstrap.min.css', 'vendor/fontawesome/css/all.min.css', 'app/css/tokens.css', 'app/css/app.css', 'app/css/complements.css', 'app/css/myevc.css'] as $css)
<link rel="stylesheet" href="/assets/{{ $css }}?v={{ filemtime(public_path('assets/'.$css)) }}">
@endforeach
<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js?v={{ filemtime(public_path('assets/vendor/bootstrap/bootstrap.bundle.min.js')) }}"></script>
<script src="/assets/app/js/myevc.js?v={{ filemtime(public_path('assets/app/js/myevc.js')) }}"></script>
</head>
<body>
<header class="resp-top"><div class="resp-in"><x-logo variant="logo-horizontal-negatif" /><span>{{ $programme ?? 'Programme RECO 60' }}</span></div></header>
<main class="resp-in resp-main">{{ $slot }}</main>
<footer class="resp-in small muted pb-4">École Virtuelle des Créatifs · +225 07 47 25 95 07</footer>
<div class="toast-container position-fixed bottom-0 end-0 p-3" id="toasts" style="z-index:1100"></div>
</body>
</html>
