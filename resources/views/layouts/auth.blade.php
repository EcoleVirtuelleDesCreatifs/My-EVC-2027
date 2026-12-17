<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>@yield('title', 'Connexion') · MY EVC</title>
<meta name="robots" content="noindex, nofollow">
<meta name="description" content="@yield('description', 'Espace MY EVC : connectez-vous pour accéder à vos cours, travaux, rendus et documents de scolarité de l’École Virtuelle des Créatifs.')">
<meta name="theme-color" content="#1E1B4B">
<link rel="icon" type="image/svg+xml" href="/assets/app/img/symbole-couleur.svg">
<link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css?v={{ filemtime(public_path('assets/vendor/bootstrap/bootstrap.min.css')) }}">
<link rel="stylesheet" href="/assets/vendor/fontawesome/css/all.min.css?v={{ filemtime(public_path('assets/vendor/fontawesome/css/all.min.css')) }}">
<link rel="stylesheet" href="/assets/app/css/tokens.css?v={{ filemtime(public_path('assets/app/css/tokens.css')) }}">
<link rel="stylesheet" href="/assets/app/css/app.css?v={{ filemtime(public_path('assets/app/css/app.css')) }}">
<link rel="stylesheet" href="/assets/app/css/complements.css?v={{ filemtime(public_path('assets/app/css/complements.css')) }}">
<script>try{const t=localStorage.getItem('myevc-theme');if(t&&t!=='auto')document.documentElement.setAttribute('data-theme',t)}catch(e){}</script>
</head>
<body>
<div class="login2">
  <div class="l2-art">
    <a href="{{ route('site.accueil') }}" class="l2-logo" aria-label="Site de l'EVC"><x-logo variant="logo-horizontal-negatif" /></a>
    <a class="l2-back" href="{{ route('site.accueil') }}"><i class="fa-solid fa-arrow-left"></i>Retour au site de l'EVC</a>
    <div class="l2-copy"><h1>De la préinscription à la <em>certification</em>, un seul parcours.</h1>
      <p>Formations, séances, travaux pratiques, bibliothèque, paiements et certificats : tout votre parcours EVC au même endroit.</p></div>
  </div>
  <div class="l2-form"><div class="box">
    <div class="l2-mlogo"><x-logo variant="logo-horizontal-couleur" /></div>
    <a class="l2-back l2-back-m" href="{{ route('site.accueil') }}"><i class="fa-solid fa-arrow-left"></i>Site de l'EVC</a>
    @yield('content')
  </div></div>
</div>
<script>
/* Jeton de sécurité renouvelé avant l'envoi si la page est ouverte depuis plus de 10 minutes ; un seul envoi à la fois. */
(() => {
  const form = document.querySelector('.l2-form form[method="POST"]');
  if (!form) return;
  const ouverte = Date.now(), bouton = form.querySelector('[type="submit"]');
  let envoi = false;
  const liberer = () => { envoi = false; if (bouton) bouton.disabled = false; };
  addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
  form.addEventListener('submit', async e => {
    if (envoi) { e.preventDefault(); return; }
    envoi = true;
    if (bouton) setTimeout(() => { bouton.disabled = true; });
    setTimeout(liberer, 15000);
    if (Date.now() - ouverte < 600000) return;
    e.preventDefault();
    try {
      const r = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store', signal: AbortSignal.timeout(8000) });
      const jeton = new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('.l2-form input[name="_token"]');
      if (r.ok && r.redirected && !jeton) { location.href = r.url; return; }   // déjà connecté dans un autre onglet
      if (jeton) form.querySelector('input[name="_token"]').value = jeton.value;
    } catch (err) {}
    form.submit();
  });
})();
</script>
</body>
</html>
