@extends('layouts.site')
@section('title', "Bureautique & informatique (GIA) · EVC — École Virtuelle des Créatifs")
@section('description', "Formation bureautique à Abidjan : ".$publicCourse->months." mois, ".number_format($publicCourse->price, 0, ',', ' ')." FCFA. Word, Excel, PowerPoint, programme et inscription à l'EVC.")
@section('og_image', '/assets/site/img/galerie/formations/gestion-informatique.png')
@section('page', 'formations')

@section('content')
@verbatim
<header class="page-head">
  <div class="bg"><img decoding="async" fetchpriority="high" src="/assets/site/img/galerie/formations/gestion-informatique.png" alt="Formation bureautique et informatique (GIA) à l’EVC Abidjan"></div>
  <div class="container">
    <nav class="crumb" aria-label="Fil d'Ariane"><a href="/">Accueil</a><span>/</span><a href="/formations">Formations</a><span>/</span><span>Bureautique GIA</span></nav>
@endverbatim
    <h1 class="mb-3 reveal">Formation bureautique : Word, Excel et PowerPoint <span>à&nbsp;Abidjan</span></h1>
    <p class="mb-0 reveal d1">Word, Excel, PowerPoint, Google : devenez la personne sur qui tout le bureau peut compter.</p>
    <div class="d-flex flex-wrap gap-2 mt-4 reveal d2"><span class="pill"><b>{{ $publicCourse->months }} MOIS</b>En ligne et en présentiel</span><span class="pill"><b>{{ number_format($publicCourse->price, 0, ',', ' ') }} F</b>Paiement en 2 fois</span><span class="pill"><b>CERTIFIANT</b>Certificat + recommandation</span></div>
    @unless ($publicCourse->active)<p class="mt-3 mb-0">Les préinscriptions à cette formation sont actuellement fermées.</p>@endunless
@verbatim
  </div>
</header>
<section class="section">
  <div class="container"><div class="row g-5">
    <div class="col-lg-8">
      <span class="kicker reveal">Compétences développées</span>
      <h2 class="title reveal d1">Ce que vous saurez <span class="hl">faire en sortant</span></h2>
      <ul class="check-list cols mb-5 reveal d2"><li><svg class="ico"><use href="#i-check"/></svg><span>Environnement informatique</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Organisation des fichiers et dossiers</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Traitement de texte avec Word</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Données et analyse avec Excel</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Présentations PowerPoint</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Services Google en entreprise</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Courriels et communication</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Documents administratifs</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Outils collaboratifs et productivité</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Organisation de l'information</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Initiation à Canva et aux outils numériques</span></li></ul>

      <h3 class="h4 mb-3 reveal">Outils maîtrisés</h3>
      <div class="tools-row mb-5 reveal"><div class="tool"><i style="background:#2B579A;color:#fff">W</i>Word</div><div class="tool"><i style="background:#217346;color:#fff">X</i>Excel</div><div class="tool"><i style="background:#D24726;color:#fff">P</i>PowerPoint</div><div class="tool"><i style="background:#4285F4;color:#fff">G</i>Google Workspace</div><div class="tool"><i style="background:#00C4CC;color:#fff">C</i>Canva</div></div>

      <div class="card-evc mb-5 reveal" style="background:#FBF8F1;border-color:#EDE4D4;height:auto"><h5 class="mb-3" style="color:var(--navy)">Cette formation est faite pour vous si…</h5><ul class="check-list mb-0"><li><svg class="ico"><use href="#i-check"/></svg><span>Vous voulez être opérationnel rapidement dans un environnement de bureau</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Vous visez l’assistanat, l’administration ou une remise à niveau numérique</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Format intensif de 2 mois : volume horaire renforcé et certification GIA incluse</span></li></ul></div>

            <span class="kicker reveal">Programme</span>
      <h2 class="title reveal d1">Le contenu, <span class="hl">module par module</span></h2>
      <div class="accordion module mb-5 reveal" id="mods"><div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#mod0" aria-expanded="true"><span class="mn">01</span>Environnement informatique</button></h3><div id="mod0" class="accordion-collapse collapse show" data-bs-parent="#mods"><div class="accordion-body">Système, fichiers, dossiers, sauvegarde et bonnes pratiques.</div></div></div><div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#mod1" aria-expanded="false"><span class="mn">02</span>Word</button></h3><div id="mod1" class="accordion-collapse collapse" data-bs-parent="#mods"><div class="accordion-body">Documents administratifs, courriers, rapports et mise en forme professionnelle.</div></div></div><div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#mod2" aria-expanded="false"><span class="mn">03</span>Excel</button></h3><div id="mod2" class="accordion-collapse collapse" data-bs-parent="#mods"><div class="accordion-body">Tableaux, formules, tableaux de suivi, analyse et graphiques.</div></div></div><div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#mod3" aria-expanded="false"><span class="mn">04</span>PowerPoint & Canva</button></h3><div id="mod3" class="accordion-collapse collapse" data-bs-parent="#mods"><div class="accordion-body">Présentations claires et visuels simples et efficaces.</div></div></div><div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#mod4" aria-expanded="false"><span class="mn">05</span>Google & collaboration</button></h3><div id="mod4" class="accordion-collapse collapse" data-bs-parent="#mods"><div class="accordion-body">Gmail, Drive, Docs, Sheets, agendas et travail d'équipe.</div></div></div><div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#mod5" aria-expanded="false"><span class="mn">06</span>RECO 60</button></h3><div id="mod5" class="accordion-collapse collapse" data-bs-parent="#mods"><div class="accordion-body">Organiser des documents, structurer des données, améliorer des processus réels.</div></div></div></div>

      <div class="row g-4 mb-2">
        <div class="col-md-7 reveal"><div class="card-evc"><span class="ic"><svg class="ico"><use href="#i-brief"/></svg></span><h5>Débouchés</h5><div class="mt-2"><span class="job"><svg class="ico"><use href="#i-brief"/></svg>Assistant administratif</span><span class="job"><svg class="ico"><use href="#i-brief"/></svg>Agent de bureau</span><span class="job"><svg class="ico"><use href="#i-brief"/></svg>Assistant polyvalent</span><span class="job"><svg class="ico"><use href="#i-brief"/></svg>Soutien informatique</span><span class="job"><svg class="ico"><use href="#i-brief"/></svg>Fonctions exigeant la maîtrise des outils numériques</span></div></div></div>
        <div class="col-md-5 reveal d1"><div class="card-evc" style="background:var(--navy);border-color:var(--navy)"><span class="ic" style="background:rgba(255,255,255,.08);color:var(--gold)"><svg class="ico"><use href="#i-star"/></svg></span><h5 class="text-white">Immersion : RECO 60</h5><p style="color:#C3CBE7" class="mb-3">60 jours pour améliorer des processus réels : tableaux de suivi, données, présentations.</p><a href="/studio-creative#reco60" class="link-arrow" style="color:var(--gold)">En savoir plus <svg class="ico"><use href="#i-arrow"/></svg></a></div></div>
      </div>
      <div class="mt-5" data-slider><div class="d-flex flex-wrap justify-content-between align-items-end gap-4 mb-4 ">
  <div style="max-width:720px"><span class="kicker reveal">En images</span><h2 class="title mb-2 reveal d1">La formation en pratique</h2></div>
  <div class="slider-ctrl"><div class="slider-progress me-2 d-none d-md-block"><i></i></div><button data-prev aria-label="Précédent"><svg class="ico"><use href="#i-left"/></svg></button><button data-next aria-label="Suivant"><svg class="ico"><use href="#i-right"/></svg></button></div>
</div><div class="evc-track"><a href="/assets/site/img/galerie/formations/gestion-informatique.png" data-lb="f" data-caption="Bureautique GIA à l'EVC" class="ratio-photo d-block" style="width:min(300px,75vw);aspect-ratio:4/3;border-radius:1rem"><img decoding="async" src="/assets/site/img/galerie/formations/gestion-informatique.png" alt="Apprenants en formation" loading="lazy"></a><a href="/assets/site/img/galerie/apprendre/009.jpg" data-lb="f" data-caption="Apprendre un métier" class="ratio-photo d-block" style="width:min(300px,75vw);aspect-ratio:4/3;border-radius:1rem"><img decoding="async" src="/assets/site/img/galerie/apprendre/009.jpg" alt="Apprenants en formation" loading="lazy" sizes="(min-width: 400px) 300px, 75vw"></a><a href="/assets/site/img/galerie/apprendre/010.jpg" data-lb="f" data-caption="Apprendre un métier" class="ratio-photo d-block" style="width:min(300px,75vw);aspect-ratio:4/3;border-radius:1rem"><img decoding="async" src="/assets/site/img/galerie/apprendre/010.jpg" alt="Apprenants en formation" loading="lazy" sizes="(min-width: 400px) 300px, 75vw"></a><a href="/assets/site/img/galerie/apprendre/011.jpg" data-lb="f" data-caption="Apprendre un métier" class="ratio-photo d-block" style="width:min(300px,75vw);aspect-ratio:4/3;border-radius:1rem"><img decoding="async" src="/assets/site/img/galerie/apprendre/011.jpg" alt="Apprenants en formation" loading="lazy" sizes="(min-width: 400px) 300px, 75vw"></a><a href="/assets/site/img/galerie/apprendre/003.jpg" data-lb="f" data-caption="Apprendre un métier" class="ratio-photo d-block" style="width:min(300px,75vw);aspect-ratio:4/3;border-radius:1rem"><img decoding="async" src="/assets/site/img/galerie/apprendre/003.jpg" alt="Apprenants en formation" loading="lazy" sizes="(min-width: 400px) 300px, 75vw"></a></div></div>
    </div>
    <div class="col-lg-4">
      <aside class="sticky-card reveal">
@endverbatim
        <div class="sc-head"><span class="kicker light mb-2">Tarif · {{ $publicCourse->months }} mois</span><div class="amount">{{ number_format($publicCourse->price, 0, ',', ' ') }} <small style="font-size:1rem">FCFA</small></div><small style="color:#B5BEDD">Paiement en 2 fois : {{ number_format($publicCourse->deposit, 0, ',', ' ') }} FCFA à l'inscription, puis {{ number_format($publicCourse->balance(), 0, ',', ' ') }} FCFA en cours de formation</small><small class="d-block mt-1" style="color:#B5BEDD">Format intensif de 2 mois : volume horaire renforcé et certification GIA incluse</small></div>
        <div class="sc-body">
          <div class="row-i"><span>Durée</span><b>{{ $publicCourse->months }} mois</b></div>
@verbatim
          <div class="row-i"><span>Rythme</span><b>En ligne et en présentiel</b></div>
          <div class="row-i"><span>Lieu</span><b>Abidjan (Palmeraie) & en ligne</b></div>
          <div class="row-i"><span>Prérequis</span><b>Aucun diplôme exigé</b></div>
          <div class="row-i"><span>Apprenants</span><b>18 pays</b></div>
          <div class="row-i"><span>Immersion</span><b>60 jours de terrain</b></div>
          <div class="row-i"><span>Certificat</span><b><a href="https://verification.ecolevirtuelledescreatifs.com/" target="_blank" rel="noopener">Vérifiable en ligne</a></b></div>
          <h6 class="mt-4 mb-2" style="font-size:.85rem">Inclus</h6>
          <ul class="check-list small mb-4"><li><svg class="ico"><use href="#i-check"/></svg><span>Certificat et lettre de recommandation (sous conditions)</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Espace étudiant My EVC</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Kit étudiant et T-shirt EVC</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Coaching personnalisé</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Classes virtuelles</span></li><li><svg class="ico"><use href="#i-check"/></svg><span>Opportunités de stage</span></li></ul>
          <a href="/preinscription#gia" class="btn btn-evc w-100 mb-2">Préinscription à cette formation</a>
          <a href="https://wa.me/2250747259507?text=INFORMATION%20Bureautique%20GIA" target="_blank" rel="noopener" class="btn btn-wa w-100 d-inline-flex justify-content-center align-items-center gap-2"><svg class="ico"><use href="#i-wa"/></svg> Poser une question</a>
          <p class="small text-muted-evc text-center mt-3 mb-0">Un conseiller vous oriente avant toute inscription</p>
        </div>
      </aside>
    </div>
  </div></div>
</section>

<section class="section pt-0">
  <div class="container">
    <div class="mb-5" style="max-width:820px"><span class="kicker reveal">Au bureau, concrètement</span><h2 class="title reveal d1">Une formation bureautique <span class="hl">pour travailler vite et bien</span></h2><p class="lead-evc reveal d2">Un courrier propre, un tableau juste, une présentation claire : ce sont les gestes que toute entreprise attend. La formation bureautique et informatique de l’EVC, appelée GIA pour gestion informatique appliquée, part des bases de l’ordinateur et vous mène à l’autonomie sur les outils du bureau.</p></div>
    <div class="row g-4">
      <div class="col-md-6 reveal"><div class="card-evc"><h3 class="h5 mb-3 fw-bold" style="color:var(--navy)">Formation Excel à Abidjan : des tableaux qui servent à décider</h3><p class="mb-2">Vous apprenez à saisir et organiser des données, à écrire des formules, à mettre en forme un tableau et à le transformer en graphique. C’est ce qui permet de suivre des ventes, de tenir une liste de présence, de préparer un budget ou de connaître l’état d’un stock.</p><p class="mb-2">L’objectif n’est pas de connaître toutes les fonctions d’Excel, mais de construire un tableau de suivi fiable, que vos collègues comprennent et peuvent mettre à jour.</p></div></div>
      <div class="col-md-6 reveal d1"><div class="card-evc"><h3 class="h5 mb-3 fw-bold" style="color:var(--navy)">Formation Word : des documents professionnels</h3><p class="mb-2">Courriers, rapports, comptes rendus : vous travaillez la structure, les styles, les tableaux et la mise en page. Vous apprenez à produire un document administratif soigné, facile à relire et à corriger.</p></div></div>
      <div class="col-md-6 reveal"><div class="card-evc"><h3 class="h5 mb-3 fw-bold" style="color:var(--navy)">PowerPoint et Canva : présenter une idée</h3><p class="mb-2">Vous construisez des présentations lisibles, avec une idée par page et des visuels simples. L’initiation à Canva vous permet de créer rapidement une annonce ou un support interne sans être graphiste.</p></div></div>
      <div class="col-md-6 reveal d1"><div class="card-evc"><h3 class="h5 mb-3 fw-bold" style="color:var(--navy)">Google Workspace : travailler à plusieurs</h3><p class="mb-2">Gmail, Drive, Docs, Sheets et les agendas partagés sont présentés en situation : classer ses messages, partager un dossier, modifier un document à plusieurs et organiser une réunion.</p></div></div>
      <div class="col-md-6 reveal"><div class="card-evc"><h3 class="h5 mb-3 fw-bold" style="color:var(--navy)">À qui s’adresse cette formation ?</h3><p class="mb-2">Aux futurs assistants, aux agents administratifs, aux entrepreneurs qui gèrent seuls leurs documents et à toute personne qui veut se remettre à niveau. Si vous n’êtes pas à l’aise avec un ordinateur, vous êtes au bon endroit : le premier module y est consacré.</p></div></div>
      <div class="col-md-6 reveal d1"><div class="card-evc"><h3 class="h5 mb-3 fw-bold" style="color:var(--navy)">RECO 60 : appliquer en situation réelle</h3><p class="mb-2">Pendant 60 jours, vous organisez des documents, construisez des tableaux de suivi, préparez des présentations et améliorez des processus. Vous rédigez ensuite un rapport d’activité documenté. <a href="/studio-creative#reco60">Comprendre le RECO 60</a>.</p></div></div>
    </div>
  </div>
</section>

<section class="section bg-cream pt-5">
  <div class="container"><div class="row g-5">
    <div class="col-lg-4"><span class="kicker reveal">Questions fréquentes</span><h2 class="title reveal d1">Avant de <span class="hl">vous lancer</span></h2></div>
    <div class="col-lg-8 reveal d1"><div class="accordion faq" id="faqF">
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#fq1" aria-expanded="true">Je pars de zéro, est-ce pour moi ?</button></h3><div id="fq1" class="accordion-collapse collapse show" data-bs-parent="#faqF"><div class="accordion-body">Oui. Nos formations sont ouvertes à tous les profils, même sans formation initiale. On commence par les bases, pas à pas.</div></div></div>
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#fq2">Je ne suis pas à l'aise avec un ordinateur, est-ce un problème ?</button></h3><div id="fq2" class="accordion-collapse collapse" data-bs-parent="#faqF"><div class="accordion-body">Non. Le programme commence par l'environnement informatique et l'organisation des fichiers, pas à pas.</div></div></div>
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#fq3">Comment obtient-on le certificat ?</button></h3><div id="fq3" class="accordion-collapse collapse" data-bs-parent="#faqF"><div class="accordion-body">Il est délivré après validation du parcours, des projets et du dispositif pratique (RECO 60), avec une lettre de recommandation. Il se mérite : c'est ce qui lui donne de la valeur auprès des employeurs.</div></div></div>
      <div class="accordion-item"><h3 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#fq4">Puis-je suivre la formation depuis l'étranger ?</button></h3><div id="fq4" class="accordion-collapse collapse" data-bs-parent="#faqF"><div class="accordion-body">Oui. Nos apprenants viennent de 18 pays. Les cours, ressources et évaluations sont accessibles dans My EVC. Contact France : +33 6 05 66 88 23.</div></div></div>
    </div></div>
  </div></div>
</section>

<section class="section f-index-section">
  <div class="container"><span class="kicker reveal">Découvrir aussi</span><h2 class="title mb-4 reveal d1">Nos autres formations</h2><div class="f-index"><a href="/formation-design" class="f-index-item reveal"><span class="f-index-num" style="--accent:var(--orange)">01</span><span class="f-index-media"><img loading="lazy" decoding="async" src="/assets/site/img/galerie/formations/infographie.png" alt="Infographie &amp; design graphique" sizes="96px"><span class="dur">4 MOIS</span></span><span class="f-index-body"><span class="f-index-title">Infographie &amp; design graphique</span><span class="f-index-desc">Vous aimez les couleurs, les images, les idées ? En 4 mois, apprenez à créer des logos, des affiches et des visuels de niveau professionnel.</span><span class="f-index-tools"><span>PHOTOSHOP</span><span>ILLUSTRATOR</span><span>INDESIGN</span></span></span><span class="f-index-side"><span class="f-index-price">185 000 FCFA<small>ou 2 × : 95 000 + 90 000 FCFA</small></span><span class="f-index-go"><svg class="ico"><use href="#i-arrow"/></svg></span></span></a><a href="/formation-community-management" class="f-index-item reveal d1"><span class="f-index-num" style="--accent:var(--royal)">02</span><span class="f-index-media"><img loading="lazy" decoding="async" src="/assets/site/img/galerie/formations/community-management.png" alt="Community management &amp; social media" sizes="96px"><span class="dur">2 MOIS</span></span><span class="f-index-body"><span class="f-index-title">Community management &amp; social media</span><span class="f-index-desc">Facebook, Instagram, TikTok : apprenez à animer une communauté, à créer des contenus qui marchent et à mesurer vos résultats.</span><span class="f-index-tools"><span>FACEBOOK</span><span>INSTAGRAM</span><span>TIKTOK</span><span>PUBLICITÉ SOCIALE</span></span></span><span class="f-index-side"><span class="f-index-price">165 000 FCFA<small>ou 2 × : 85 000 + 80 000 FCFA</small></span><span class="f-index-go"><svg class="ico"><use href="#i-arrow"/></svg></span></span></a></div></div>
</section>

@endverbatim
@include('site._livres-lies', ['titre' => 'Des livres pour aller plus loin'])
@verbatim
<section class="pt-4">
  <div class="container">
    <div class="cta-band reveal">
      <div class="bg"><img decoding="async" src="/assets/site/img/galerie/formations/gestion-informatique.png" alt="Formation bureautique et informatique (GIA) à l’EVC Abidjan"></div>
      <div class="row g-4 align-items-center">
        <div class="col-lg-7">
          <span class="kicker light">Rentrée 2026–2027 · inscriptions ouvertes</span>
          <h2 class="mb-3">Envie de maîtriser le numérique ?<br><span class="hl">Choisissez votre formation.</span></h2>
          <p class="mb-0">Écrivez « INSCRIPTION » sur WhatsApp ou pré-inscrivez-vous en ligne : un conseiller vous recontacte et vous oriente.</p>
        </div>
        <div class="col-lg-5 d-flex flex-wrap gap-3 justify-content-lg-end">
          <a href="/preinscription" class="btn btn-evc btn-lg d-inline-flex align-items-center gap-2">Préinscription en ligne <svg class="ico ico-arrow"><use href="#i-arrow"/></svg></a>
          <a href="https://wa.me/2250747259507?text=INSCRIPTION" target="_blank" rel="noopener" class="btn btn-outline-light btn-lg d-inline-flex align-items-center gap-2"><svg class="ico"><use href="#i-wa"/></svg> WhatsApp</a>
        </div>
      </div>
    </div>
  </div>
</section>
@endverbatim
@endsection
