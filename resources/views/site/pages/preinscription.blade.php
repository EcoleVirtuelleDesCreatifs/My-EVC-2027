@extends('layouts.site')
@section('title', "Préinscription · EVC — École Virtuelle des Créatifs")
@section('description', "Préinscrivez-vous en ligne aux formations de l'EVC à Abidjan : choisissez vos formations et présentez votre projet en 4 étapes. Réponse sous 48 h.")
@section('og_image', '/assets/site/img/ceremonie.jpg')
@section('page', 'preinscription')

@section('content')
@verbatim
<header class="page-head">
  <div class="bg"><img decoding="async" src="/assets/site/img/remise-1.jpg" alt="" aria-hidden="true"></div>
  <div class="container">
    <nav class="crumb" aria-label="Fil d'Ariane"><a href="/">Accueil</a><span>/</span><span>Préinscription</span></nav>
    <h1 class="mb-3 reveal">Préinscription <span>2026–2027</span></h1>
    <p class="mb-0 reveal d1">Quatre étapes simples, environ 4 minutes. Seule votre photo d'identité est demandée : vous compléterez le reste de votre dossier ensuite depuis votre espace MY EVC. Un conseiller vous recontacte pour finaliser votre admission.</p>
    
  </div>
</header>
<section class="section pi">
  <div class="container">
    <div class="row g-5">
      <div class="col-lg-8">
        <ol class="pi-stepper" id="piStepper"><li data-s="0"><i>1</i><span>Formations</span></li><li data-s="1"><i>2</i><span>Identité & contact</span></li><li data-s="2"><i>3</i><span>Votre projet</span></li><li data-s="3"><i>4</i><span>Validation</span></li></ol>
        <div class="pi-bar"><i id="piBar"></i></div>
        <p class="pi-mstep d-md-none" id="piMstep"></p>
@endverbatim
        <form id="piForm" class="form-evc form-panel" novalidate data-max-file="{{ $uploadLimits['file'] }}" data-max-total="{{ $uploadLimits['total'] }}">
@verbatim

          <!-- 1 FORMATIONS -->
          <fieldset class="pi-step" data-step="0">
            <legend>Quelle(s) formation(s) vous intéresse(nt) ?</legend>
            <p class="pi-help">Vous pouvez en cocher plusieurs.</p>
@endverbatim
            <div class="pick-grid" data-need-one="Formations">
              @forelse ($registrationFormations as $formation)
                @php
                  $key = ['DG' => 'design', 'CM' => 'cm', 'GIA' => 'gia'][$formation->code] ?? strtolower($formation->code);
                  $color = ['DG' => 'orange', 'CM' => 'royal', 'GIA' => 'blue'][$formation->code] ?? 'royal';
                  $price = number_format($formation->price, 0, ',', ' ');
                @endphp
                <label class="pick"><input type="checkbox" name="Formations" value="{{ $formation->name }}" data-key="{{ $key }}" data-price="{{ $price }}"><span><i class="pk-l" style="background:var(--{{ $color }})">{{ $loop->iteration }}</i><b>{{ $formation->name }}</b><small>{{ $formation->months }} mois · {{ $price }} FCFA</small><em class="pk-c"><svg class="ico"><use href="#i-check"/></svg></em></span></label>
              @empty
                <p class="alert alert-info">Aucune formation n’est actuellement ouverte aux préinscriptions. <a href="/contact">Contactez l’école</a> pour connaître les prochaines ouvertures.</p>
              @endforelse
            </div>
@verbatim
            <div class="pi-err" data-for="Formations">Choisissez au moins une formation.</div>
          </fieldset>

          <!-- 2 IDENTITÉ -->
          <fieldset class="pi-step" data-step="1" hidden>
            <legend>Faisons connaissance</legend>
            <p class="pi-help">Tous les champs sont obligatoires.</p>
            <div class="row g-4 align-items-start">
              <div class="col-md-4">
                <label class="form-label">Photo d'identité *</label>
                <label class="avatar-up" id="avatarUp"><input type="file" name="Photo" accept="image/jpeg,image/png,image/webp" data-preview="avatar" required><span class="av-ph"><svg class="ico"><use href="#i-user"/></svg><small>Ajouter une photo</small></span><img loading="lazy" decoding="async" alt="" aria-hidden="true" hidden></label>
                <small class="pi-help d-block mt-2">JPG ou PNG, visage bien visible — obligatoire.</small>
                <div class="pi-err" data-for="Photo">Ajoutez votre photo d'identité pour continuer. Si le bouton photo ne s'ouvre pas, ouvrez cette page dans Chrome ou Safari, hors de WhatsApp ou Facebook.</div>
              </div>
              <div class="col-md-8"><div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="piNom">Nom *</label><input class="form-control" id="piNom" name="Nom" required autocomplete="family-name"></div>
                <div class="col-md-6"><label class="form-label" for="piPrenom">Prénoms *</label><input class="form-control" id="piPrenom" name="Prénoms" required autocomplete="given-name"></div>
                <div class="col-md-6"><label class="form-label">Genre *</label><div class="chips-in"><label class="cin"><input type="radio" name="Genre" value="Femme" required><span>Femme</span></label><label class="cin"><input type="radio" name="Genre" value="Homme"><span>Homme</span></label></div></div>
                <div class="col-md-6"><label class="form-label" for="piNais">Date de naissance *</label><input class="form-control" id="piNais" name="Date de naissance" type="date" required></div>
                <div class="col-md-6"><label class="form-label" for="piNat">Nationalité *</label><input class="form-control" id="piNat" name="Nationalité" required placeholder="Exemple : Ivoirienne"></div>
                <div class="col-md-6"><label class="form-label" for="piTel">Téléphone / WhatsApp *</label><input class="form-control" id="piTel" name="Téléphone" type="tel" inputmode="tel" required placeholder="+225 …" autocomplete="tel"></div>
                <div class="col-12"><label class="form-label" for="piMail">E-mail *</label><input class="form-control" id="piMail" name="E-mail" type="email" inputmode="email" required autocomplete="email"></div>
              </div></div>
              <div class="col-12"><h6 class="pi-sub">Lieu de résidence</h6><div class="row g-3">
                <div class="col-md-4"><label class="form-label" for="piPays">Pays *</label><input class="form-control" id="piPays" name="Pays" required value="Côte d'Ivoire"></div>
                <div class="col-md-4"><label class="form-label" for="piVille">Ville *</label><input class="form-control" id="piVille" name="Ville" required placeholder="Exemple : Abidjan"></div>
                <div class="col-md-4"><label class="form-label" for="piCommune">Commune / quartier *</label><input class="form-control" id="piCommune" name="Commune" required placeholder="Exemple : Cocody"></div>
              </div></div>
            </div>
          </fieldset>

          <!-- 3 PROJET -->
          <fieldset class="pi-step" data-step="2" hidden>
            <legend>Votre projet</legend>
            <p class="pi-help">Tous les champs sont obligatoires.</p>
            <div class="row g-3">
              <div class="col-md-6"><label class="form-label">Situation actuelle *</label><div class="chips-in"><label class="cin"><input type="radio" name="Situation" value="Élève" required><span>Élève</span></label><label class="cin"><input type="radio" name="Situation" value="Étudiant(e)"><span>Étudiant(e)</span></label><label class="cin"><input type="radio" name="Situation" value="Salarié(e)"><span>Salarié(e)</span></label><label class="cin"><input type="radio" name="Situation" value="En recherche"><span>En recherche</span></label></div></div>
              <div class="col-md-6"><label class="form-label" for="piNiv">Niveau d'études *</label><select class="form-select" id="piNiv" name="Niveau d'études" required><option value="">Choisir…</option><option>Sans diplôme</option><option>BEPC</option><option>BAC</option><option>BTS / BAC+2</option><option>Licence / BAC+3</option><option>Master / BAC+5</option><option>Autre</option></select></div>
              <div class="col-md-6"><label class="form-label" for="piObj">Votre objectif principal *</label><select class="form-select" id="piObj" name="Objectif" required><option value="">Choisir…</option><option>Trouver un emploi</option><option>Obtenir un stage</option><option>Me lancer en freelance</option><option>Évoluer dans mon poste</option><option>Développer mon entreprise</option><option>Me reconvertir</option></select></div>
              <div class="col-md-6"><label class="form-label" for="piSrc">Comment avez-vous connu l'EVC ? *</label><select class="form-select" id="piSrc" name="Source" required><option value="">Choisir…</option><option>Réseaux sociaux</option><option>Bouche-à-oreille</option><option>Ancien apprenant</option><option>Recherche Google</option><option>Événement / Caravane Digitale</option><option>Autre</option></select></div>
              <div class="col-12"><label class="form-label" for="piMotiv">Pourquoi voulez-vous suivre cette formation ? *</label><textarea class="form-control" id="piMotiv" name="Motivation" rows="3" required minlength="20" placeholder="Votre projet, ce que vous voulez faire après…"></textarea><small class="pi-help">20 caractères minimum.</small></div>
              @endverbatim
              <div class="col-12"><label class="form-label" for="piInscription">Date souhaitée d’inscription et de paiement *</label><input class="form-control" id="piInscription" name="Date souhaitée d’inscription et de paiement" type="date" required min="{{ now()->toDateString() }}">
@verbatim<small class="pi-help">Indiquez la date à laquelle vous prévoyez de finaliser votre inscription et d’effectuer votre premier paiement. Cette date est indicative : aucun paiement n’est demandé lors de la préinscription.</small></div>

              <!-- Questions conditionnelles par formation -->
              <div class="col-12" data-form-only="design"><h6 class="pi-sub">Vos outils de création</h6>
                <label class="form-label">Avez-vous déjà utilisé ces logiciels : Photoshop, Illustrator, InDesign ? *</label>
                <div class="chips-in"><label class="cin"><input type="radio" name="Logiciels de création" value="Oui" required><span>Oui</span></label><label class="cin"><input type="radio" name="Logiciels de création" value="Non"><span>Non</span></label></div>
              </div>
              <div class="col-12" data-form-only="design" data-show-if="Logiciels de création=Oui">
                <label class="form-label">Ajoutez vos réalisations (images ou PDF) *</label>
                <label class="drop sm" data-drop data-need-files="Réalisations"><input type="file" name="Réalisations" accept="image/jpeg,image/png,image/webp,application/pdf" multiple data-max="8"><span><svg class="ico"><use href="#i-plus"/></svg><small>Glissez-déposez ou cliquez — jusqu’à 8 fichiers (10 Mo chacun)</small></span></label>
                <div class="mt-2 d-flex flex-column gap-2" data-files="Réalisations"></div>
                <div class="pi-err" data-for="Réalisations">Ajoutez au moins une réalisation.</div>
              </div>
              <div class="col-12" data-form-only="cm"><h6 class="pi-sub">Vos réseaux sociaux</h6>
                <label class="form-label">Avez-vous déjà créé une page Facebook, Instagram, LinkedIn ou X ? *</label>
                <div class="chips-in"><label class="cin"><input type="radio" name="Pages réseaux sociaux" value="Oui" required><span>Oui</span></label><label class="cin"><input type="radio" name="Pages réseaux sociaux" value="Non"><span>Non</span></label></div>
              </div>
              <div class="col-12" data-form-only="cm" data-show-if="Pages réseaux sociaux=Oui">
                <label class="form-label" for="piLiens">Liens de vos pages et profils *</label>
                <textarea class="form-control" id="piLiens" name="Liens pages et profils" rows="2" required placeholder="https://facebook.com/…&#10;https://instagram.com/…"></textarea>
              </div>
              <div class="col-12" data-form-only="gia"><h6 class="pi-sub">Vos outils bureautiques</h6>
                <label class="form-label">Avez-vous déjà utilisé Word, Excel ou Canva ? *</label>
                <div class="chips-in"><label class="cin"><input type="radio" name="Logiciels bureautique" value="Oui" required><span>Oui</span></label><label class="cin"><input type="radio" name="Logiciels bureautique" value="Non"><span>Non</span></label></div>
              </div>

              <!-- Contact d'urgence (toutes formations) -->
              <div class="col-12"><h6 class="pi-sub">En cas d’urgence — personne à contacter</h6><div class="row g-3">
                <div class="col-md-6"><label class="form-label" for="piUrNom">Nom *</label><input class="form-control" id="piUrNom" name="Contact - Nom" required></div>
                <div class="col-md-6"><label class="form-label" for="piUrPrenom">Prénom(s) *</label><input class="form-control" id="piUrPrenom" name="Contact - Prénoms" required></div>
                <div class="col-md-4"><label class="form-label" for="piUrTel">WhatsApp *</label><input class="form-control" id="piUrTel" name="Contact - WhatsApp" type="tel" inputmode="tel" required placeholder="+225 …"></div>
                <div class="col-md-4"><label class="form-label" for="piUrLien">Lien avec vous *</label><input class="form-control" id="piUrLien" name="Contact - Lien" required placeholder="Mère, frère, ami…"></div>
                <div class="col-md-4"><label class="form-label" for="piUrVille">Ville *</label><input class="form-control" id="piUrVille" name="Contact - Ville" required></div>
              </div></div>
            </div>
          </fieldset>

<!-- 4 VALIDATION -->
          <fieldset class="pi-step" data-step="3" hidden>
            <legend>Vérifiez et envoyez</legend>
            <div class="pi-help-box mb-3"><b>Et ensuite ?</b><span class="small">Après votre préinscription, vous compléterez votre dossier (pièce d'identité, bulletins, personne à contacter) depuis votre espace <b>MY EVC</b>.</span></div>
            <div class="recap" id="piRecap"></div>
            <div class="pi-consents">
              <div class="form-check"><input class="form-check-input" type="checkbox" id="c1" required><label class="form-check-label" for="c1">J'ai lu et j'accepte les <a href="/conditions-generales-vente" target="_blank">conditions d'inscription</a> et le <a href="/reglement-interieur" target="_blank">règlement intérieur</a>. *</label></div>
              <div class="form-check"><input class="form-check-input" type="checkbox" id="c2" required><label class="form-check-label" for="c2">J'accepte que l'EVC traite mes données pour ma préinscription, selon sa <a href="/confidentialite" target="_blank">politique de confidentialité</a>. *</label></div>
              <div class="form-check"><input class="form-check-input" type="checkbox" id="c4" required><label class="form-check-label" for="c4">Je comprends que le certificat <b>n'est pas automatique</b> : il est conditionné à la régularité administrative et financière, à la validation des projets, à l'assiduité, à la réussite du dispositif pratique et au respect du règlement intérieur. Je peux être déclaré(e) <b>non éligible</b> ; dans ce cas, je pourrai suivre une <b>session de rattrapage</b>, soumise à des frais selon les modalités fixées par l'école. *</label></div>
              <div class="form-check"><input class="form-check-input" type="checkbox" id="c3" name="Droit à l'image" value="Accepté" required><label class="form-check-label" for="c3">J'autorise l'EVC à diffuser des photos de moi prises lors des activités de l'école. *</label></div>
            </div>
          </fieldset>

          <div class="pi-nav">
            <button type="button" class="btn btn-outline-navy" id="piPrev" hidden><svg class="ico"><use href="#i-left"/></svg> Précédent</button>
            <span class="pi-saved" id="piSaved">Brouillon enregistré</span>
            <button type="button" class="btn btn-navy ms-auto" id="piNext">Continuer <svg class="ico"><use href="#i-right"/></svg></button>
            <button type="submit" class="btn btn-evc ms-auto" id="piSubmit" hidden>Envoyer ma préinscription</button>
          </div>
        </form>

        <div class="form-panel pi-done" id="piDone" hidden>
          <div class="ok"><svg class="ico"><use href="#i-check"/></svg></div>
          <h3><span id="piName">Merci,</span> votre préinscription est enregistrée !</h3>
          <p class="mb-2">Votre référence : <b id="piRef" style="font-size:1.15rem;letter-spacing:.04em"></b></p>
          <p class="text-muted-evc">Un e-mail de confirmation vient de vous être envoyé. Un conseiller étudie votre profil sous 48 heures. Vous compléterez ensuite vos documents dans MY EVC. Pour aller plus vite, envoyez aussi votre dossier sur WhatsApp.</p>
          <a href="https://wa.me/2250747259507?text=PREINSCRIPTION" id="piWa" target="_blank" rel="noopener" class="btn btn-wa btn-lg d-inline-flex align-items-center gap-2"><svg class="ico"><use href="#i-wa"/></svg> Envoyer au conseiller</a>
          <a href="/candidature/suivi" id="piSuivi" class="btn btn-outline-navy btn-lg d-inline-flex align-items-center gap-2 ms-sm-2 mt-2 mt-sm-0"><svg class="ico"><use href="#i-user"/></svg> Suivre ma candidature</a>
          <p class="small text-muted-evc mt-3 mb-0" id="piFilesNote" hidden>Vos fichiers sont bien joints à votre dossier.</p>
        </div>
      </div>

      <aside class="col-lg-4">
        <div class="pi-side">
          <h6>Votre sélection</h6>
          <div id="piSel" class="pi-sel"><span class="text-muted-evc small">Aucune formation choisie.</span></div>
          <div class="pi-total" id="piTotal" hidden><span>Total indicatif</span><b></b></div>
          <hr>
          <ul class="check-list small">
            <li><svg class="ico"><use href="#i-check"/></svg><span>Aucun paiement demandé à cette étape</span></li>
            <li><svg class="ico"><use href="#i-check"/></svg><span>Échange d'orientation avec un conseiller</span></li>
            <li><svg class="ico"><use href="#i-check"/></svg><span>Paiement en 2 fois à l'inscription définitive</span></li>
            <li><svg class="ico"><use href="#i-award"/></svg><span>Certificat délivré sous conditions</span></li>
          </ul>
          <div class="cert-cond"><b><svg class="ico"><use href="#i-award"/></svg> Le certificat n'est pas automatique</b><p>Il est délivré uniquement si l'apprenant remplit <u>toutes</u> les conditions suivantes :</p><ol><li>Régularité administrative et financière</li><li>Validation des travaux, projets et évaluations</li><li>Assiduité et engagement</li><li>Réussite du dispositif pratique (Studio Creative ou RECO 60)</li><li>Respect du règlement intérieur</li></ol><p class="mb-2"><b>Non éligible ?</b> Un apprenant peut échouer à la certification. Il peut alors suivre une <b>session de rattrapage</b>, payante, selon les modalités fixées par l'école.</p><a href="/jury-certification#rattrapage">Conditions de rattrapage</a></div>
          <div class="pi-help-box"><b>Besoin d'aide ?</b><a href="https://wa.me/2250747259507?text=PREINSCRIPTION" target="_blank" rel="noopener"><svg class="ico"><use href="#i-wa"/></svg> +225 07 47 25 95 07</a><a href="https://wa.me/33605668823?text=PREINSCRIPTION" target="_blank" rel="noopener"><svg class="ico"><use href="#i-wa"/></svg> +33 6 05 66 88 23</a></div>
        </div>
      </aside>
    </div>
  </div>
</section>
@endverbatim
<script src="/assets/site/js/preinscription.js?v={{ filemtime(public_path('assets/site/js/preinscription.js')) }}" defer></script>
@endsection
