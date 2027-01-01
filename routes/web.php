<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\Site\FormController;
use App\Http\Controllers\Site\NewsController;
use App\Http\Controllers\Site\PageController;
use App\Livewire\Admin;
use App\Livewire\Etudiant;
use App\Livewire\Formateur;
use App\Livewire\Gestion;
use App\Livewire\Shared;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/* ==========================================================================
   Site vitrine
   ========================================================================== */
Route::get('/', [PageController::class, 'home'])->name('site.accueil');
Route::get('/actualites', [NewsController::class, 'index'])->name('site.actualites');
Route::get('/actualites/flux.xml', [NewsController::class, 'flux'])->name('site.actualites.flux');
Route::get('/actualites/{news}', [NewsController::class, 'show'])->name('site.actualite');
/* Librairie : livres vendus à tous, sans compte */
Route::get('/livres', [\App\Http\Controllers\Site\LivreController::class, 'index'])->name('livres');
Route::get('/livres/{resource}-{slug}', [\App\Http\Controllers\Site\LivreController::class, 'show'])->where(['resource' => '[0-9]+', 'slug' => '[a-z0-9-]+'])->name('livre.public');
Route::post('/livres/{resource}/acheter', [\App\Http\Controllers\Site\LivreController::class, 'acheter'])->whereNumber('resource')->middleware('throttle:20,1')->name('livre.acheter');
Route::get('/livres/{resource}/apercu-{cle}.jpg', [\App\Http\Controllers\Site\LivreController::class, 'apercu'])->where(['resource' => '[0-9]+', 'cle' => '[a-f0-9]{8}'])->middleware('throttle:60,1')->name('livre.apercu');
Route::get('/candidature/suivi', [FormController::class, 'suivi'])->name('candidature.suivi');
Route::middleware(['signed', 'throttle:120,1'])->group(function () {
    Route::get('/candidature/{candidature}/questionnaire', [\App\Http\Controllers\Site\SaopController::class, 'show'])->name('candidature.questionnaire');
    Route::post('/candidature/{candidature}/questionnaire', [\App\Http\Controllers\Site\SaopController::class, 'save']);
});
Route::get('/certificats/verifier', [FormController::class, 'verifier'])->name('certificat.verifier');
Route::get('/offres-emploi', [PageController::class, 'offres'])->name('site.offres');
Route::get('/sitemap.xml', [PageController::class, 'sitemap'])->name('site.sitemap');

// Hébergements sans suivi de symlinks (LWS) : sert le disque « public » via PHP
Route::get('/storage/{path}', function (string $path) {
    abort_if(str_contains($path, '..') || ! Storage::disk('public')->exists($path), 404);

    return response()->file(Storage::disk('public')->path($path), ['Cache-Control' => str_starts_with($path, \App\Support\ResponsiveImages::STORAGE_OUTPUT.'/') ? 'public, max-age=31536000, immutable' : 'public, max-age=86400']);
})->where('path', '.+')->name('storage.public');

// Un compteur par formulaire : sur mobile, beaucoup de visiteurs partagent la même adresse IP de l'opérateur.
Route::post('/preinscription', [FormController::class, 'preinscription'])->middleware('throttle:40,1,preinscription')->name('preinscription.store');
Route::post('/contact', [FormController::class, 'contact'])->middleware('throttle:10,1,contact')->name('contact.store');
Route::post('/newsletter', [FormController::class, 'newsletter'])->middleware('throttle:10,1,newsletter')->name('newsletter.store');
Route::get('/newsletter/desinscription', [FormController::class, 'desinscriptionNewsletter'])->name('newsletter.desinscription');

/* Anciennes adresses de la maquette (…/page.html) et préfixe /fr hérité */
Route::get('/actualite-{slug}.html', fn (string $slug) => redirect()->route('site.actualite', $slug, 301));
Route::get('/{page}.html', fn (string $page) => redirect($page === 'index' ? '/' : '/'.$page, 301))->where('page', '[a-z0-9-]+');
Route::get('/fr/{path?}', fn (?string $path = null) => redirect('/'.ltrim((string) $path, '/'), 301))->where('path', '.*');

/* Anciennes URL du site v5 encore indexées (audit SEO déc. 2026) */
foreach ([
    'laureats' => '/realisations',
    'presentation' => '/ecole',
    'travaux-etudiants' => '/realisations',
    'jury' => '/jury-certification',
    'evenements' => '/actualites',
    'webtv' => '/actualites',
    'faire-un-don' => '/contact',
    'admissions/calendrier-2027' => '/admissions',
    'parcours-formateur' => '/entreprises',
    'plaquettes-formations' => '/formations',
    'politique-confidentialite' => '/confidentialite',
    'rapports-activite' => '/actualites',
    'rejoignez-nous' => '/entreprises',
] as $oldPath => $newPath) {
    Route::get('/'.$oldPath, fn () => redirect($newPath, 301));
}
// L'article exact s'il est toujours publié, sinon la liste
Route::get('/evenement/{slug}', fn (string $slug) => redirect(\App\Models\News::published()->where('slug', $slug)->exists() ? '/actualites/'.$slug : '/actualites', 301));
// Boutique fermée : 410 pour que Google retire les anciennes fiches
Route::get('/evc-store/{path?}', fn () => abort(410))->where('path', '.*');
Route::get('/rejoignez-nous/{slug}', fn () => redirect('/entreprises', 301));
Route::get('/auth/{path}', fn () => redirect('/myevc/connexion', 301))->where('path', '.*');

/* ==========================================================================
   MY EVC — connexion
   ========================================================================== */
Route::prefix('myevc')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/connexion', [AuthController::class, 'showLogin'])->name('login');
        Route::post('/connexion', [AuthController::class, 'login'])->name('login.attempt');
        Route::get('/mot-de-passe-oublie', [AuthController::class, 'showForgot'])->name('password.request');
        Route::post('/mot-de-passe-oublie', [AuthController::class, 'sendReset'])->middleware('throttle:4,1')->name('password.email');
        Route::get('/reinitialiser/{token}', [AuthController::class, 'showReset'])->name('password.reset');
        Route::post('/reinitialiser', [AuthController::class, 'reset'])->name('password.update');
    });
    Route::post('/webhooks/xpaye', \App\Http\Controllers\XpayeWebhookController::class)->middleware('throttle:240,1')->name('webhook.xpaye');
    Route::get('/webhooks/whatsapp/{jeton}', [\App\Http\Controllers\WhatsappWebhookController::class, 'verifier'])->middleware('throttle:60,1');
    Route::post('/webhooks/whatsapp/{jeton}', [\App\Http\Controllers\WhatsappWebhookController::class, 'recevoir'])->middleware('throttle:1200,1')->name('webhook.whatsapp');
    Route::get('/compte-suspendu', [AuthController::class, 'suspended'])->name('compte.suspendu');
    Route::post('/deconnexion', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

    /* Commande d'un livre par un acheteur sans compte : adresse privée, reçue par e-mail */
    Route::where(['token' => '[A-Za-z0-9]{40}'])->middleware('throttle:60,1')->group(function () {
        Route::get('/livre/commande/{token}', \App\Livewire\CommandeLivre::class)->name('livre.commande');
        Route::get('/livre/commande/{token}/telecharger', [\App\Http\Controllers\Site\LivreController::class, 'telecharger'])->name('livre.telecharger');
        Route::get('/livre/commande/{token}/recu.pdf', [PdfController::class, 'publicBookReceipt'])->name('livre.recu');
    });

    /* Studio Creative : évaluation d'un membre du jury, par lien privé signé et sans compte */
    Route::get('/jury/{evaluation}', \App\Livewire\Jury\Evaluation::class)->middleware(['signed:relative', 'throttle:60,1'])->name('jury.evaluation');
    Route::get('/jury/{evaluation}/projet', [FileController::class, 'jury'])->middleware(['signed:relative', 'throttle:30,1'])->name('jury.fichier');

    /* RECO 60 : invitation du responsable d'entreprise (lien privé), qui crée ensuite son compte */
    Route::get('/entreprise/invitation/{token}', \App\Livewire\Entreprise\Invitation::class)->middleware('throttle:60,1')->where('token', '[A-Za-z0-9]{48}')->name('reco.invitation');

    Route::middleware(['auth', 'active'])->group(function () {
        Route::get('/', fn () => redirect()->route(auth()->user()->homeRoute()))->name('myevc');
        Route::get('/notifications', Shared\Notifications::class)->name('myevc.notifications');
        Route::get('/echanges-projets', Shared\EchangesProjets::class)->name('projets.echanges');
        Route::get('/projets/{assignment}/echanges', Shared\ProjetEchanges::class)->name('projet.echanges');
        Route::get('/profil', Shared\Profil::class)->name('myevc.profil');
        Route::get('/fichiers/depot/{file}', [FileController::class, 'submission'])->name('fichier.depot');
        Route::get('/fichiers/projet/{file}', [FileController::class, 'projectFile'])->name('fichier.projet');
        Route::get('/fichiers/projet/{file}/image', [FileController::class, 'projectImage'])->name('fichier.projet.image');
        Route::get('/fichiers/outil/{tool}', [FileController::class, 'starterTool'])->name('fichier.outil');
        Route::get('/fichiers/depense/{expense}', [FileController::class, 'expenseReceipt'])->name('fichier.depense');
        Route::get('/fichiers/achat-livre/{achat}', [FileController::class, 'achat'])->name('fichier.achat');
        Route::get('/fichiers/studio/{groupe}', [FileController::class, 'studio'])->name('fichier.studio');
        Route::get('/fichiers/rapport/{report}', [FileController::class, 'finalReport'])->name('fichier.rapport');
        Route::get('/fichiers/convention/{file}', [\App\Http\Controllers\ConventionController::class, 'fichier'])->name('fichier.convention');
        Route::get('/fichiers/dossier/{student}/{kind}', [FileController::class, 'dossier'])->name('fichier.dossier');
        Route::get('/fichiers/candidature-offre/{application}', [FileController::class, 'offre'])->name('fichier.candidature.offre');
        Route::get('/fichiers/photo/{student}', [FileController::class, 'photo'])->name('fichier.photo');
        Route::get('/fichiers/candidature/{candidature}/photo', [FileController::class, 'candidaturePhoto'])->name('fichier.candidature.photo');
        Route::get('/fichiers/depot/{file}/apercu', [FileController::class, 'submissionPreview'])->name('fichier.depot.apercu');
        Route::get('/messagerie', Shared\Messagerie::class)->name('myevc.messagerie');
        Route::get('/messagerie/fichier/{message}', [FileController::class, 'message'])->name('fichier.message');
        Route::get('/videos/{video}/fichier', [FileController::class, 'video'])->name('fichier.video');
        Route::get('/reco/fichier/{entry}', [FileController::class, 'recoEntry'])->name('fichier.reco');
        Route::get('/reco/rapport/{project}', [FileController::class, 'recoReport'])->name('fichier.reco.rapport');
        Route::get('/reco/tache/{task}', [FileController::class, 'recoTask'])->name('fichier.reco.tache');
        Route::get('/reco/document/{document}', [FileController::class, 'recoDocument'])->name('fichier.reco.document');

        /* ---------- Espace entreprise (responsable RECO 60) ---------- */
        Route::prefix('espace-entreprise')->name('entreprise.')->middleware('role:entreprise')->group(function () {
            Route::get('/', \App\Livewire\Entreprise\Accueil::class)->name('accueil');
            Route::get('/evaluation', \App\Livewire\Entreprise\Evaluation::class)->name('evaluation');
            Route::get('/fiche', \App\Livewire\Entreprise\Fiche::class)->name('fiche');
        });

        /* ---------- Espace étudiant ---------- */
        Route::prefix('etudiant')->name('etudiant.')->middleware('role:etudiant')->group(function () {
            Route::get('/', Etudiant\Accueil::class)->name('accueil');
            Route::get('/cours', Etudiant\Cours::class)->name('cours');
            Route::get('/projets', Etudiant\Projets::class)->middleware('formation.active')->name('projets');
            Route::get('/projets/{assignment}', Etudiant\ProjetDetail::class)->middleware('formation.active')->name('projet');
            Route::get('/portfolio', Etudiant\Portfolio::class)->name('portfolio');
            Route::get('/publications', Etudiant\Publications::class)->name('publications');
            Route::get('/dossier-pro', Etudiant\DossierPro::class)->name('dossier');
            Route::get('/offres', Etudiant\Offres::class)->name('offres');
            Route::get('/rapport-fin-formation', Etudiant\Rapport::class)->name('rapport');
            Route::get('/e-convention/modele', [\App\Http\Controllers\ConventionController::class, 'modele'])->name('convention.modele');
            Route::get('/e-convention', Etudiant\Convention::class)->name('convention');
            Route::get('/outils-de-demarrage', Etudiant\Demarrage::class)->middleware('formation.active')->name('demarrage');
            Route::get('/bibliotheque', Etudiant\Bibliotheque::class)->middleware('formation.active')->name('bibliotheque');
            Route::get('/bibliotheque/{resource}/telecharger', [FileController::class, 'resource'])->middleware('formation.active')->name('ressource');
            Route::get('/paiements', Etudiant\Paiements::class)->name('paiements');
            Route::get('/paiements/{paiement}/retour', Etudiant\PaiementRetour::class)->name('paiement.retour');
            Route::get('/certificat', Etudiant\Certificat::class)->name('certificat');
            Route::get('/videos', Etudiant\WebTv::class)->name('webtv');
            Route::get('/videos/{video}', Etudiant\Video::class)->name('video');
            Route::get('/excellence', Etudiant\Excellence::class)->name('excellence');
            Route::get('/reco-60', Etudiant\Reco::class)->name('reco');
            Route::get('/quiz', Etudiant\Quiz::class)->middleware('formation.active')->name('quiz');
            Route::get('/quiz/{quiz}', Etudiant\QuizPassage::class)->middleware('formation.active')->name('quiz.passer');
        });

        /* ---------- Espace formateur ---------- */
        Route::prefix('formateur')->name('formateur.')->middleware('role:formateur')->group(function () {
            Route::get('/', Formateur\Accueil::class)->name('accueil');
            Route::get('/seances', Formateur\Seances::class)->name('seances');
            Route::get('/seances/{seance}/appel', Formateur\Appel::class)->name('appel');
            Route::get('/corrections', Formateur\Corrections::class)->name('corrections');
            Route::get('/bibliotheque', Admin\Bibliotheque::class)->name('bibliotheque');
            Route::get('/bibliotheque/nouvelle', Admin\RessourceEditeur::class)->name('ressource.nouvelle');
            Route::get('/bibliotheque/{resource}/modifier', Admin\RessourceEditeur::class)->name('ressource.modifier');
            Route::get('/webtv', Gestion\WebTv::class)->name('webtv');
            Route::get('/excellence', Gestion\Excellence::class)->name('excellence');
            Route::get('/reco-60', Gestion\Reco::class)->name('reco');
            Route::get('/reco-60/{project}', Gestion\RecoFiche::class)->name('reco.fiche');
            Route::get('/quiz', Gestion\Quiz::class)->name('quiz');
            Route::get('/quiz/{quiz}', Gestion\QuizEditeur::class)->name('quiz.editeur');
        });

        /* ---------- Administration ---------- */
        Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
            Route::get('/', Admin\Dashboard::class)->middleware('can:admin.dashboard')->name('dashboard');
            Route::get('/audience', Admin\Audience::class)->middleware('can:admin.dashboard')->name('audience');
            Route::get('/marketing', Admin\Marketing::class)->middleware('can:admin.parametres')->name('marketing');
            Route::get('/candidatures', Admin\Candidatures::class)->middleware('can:admin.candidatures')->name('candidatures');
            Route::get('/candidatures/{candidature}', Admin\CandidatureFiche::class)->middleware('can:admin.candidatures')->name('candidature');
            Route::get('/candidatures/fichier/{file}', [FileController::class, 'candidature'])->middleware('can:admin.candidatures')->name('candidature.fichier');
            Route::get('/etudiants', Admin\Etudiants::class)->middleware('can:admin.etudiants')->name('etudiants');
            Route::get('/etudiants/terminees', fn () => redirect()->route('admin.etudiants', ['vue' => 'terminees']))->middleware('can:admin.etudiants')->name('etudiants.terminees');
            Route::get('/etudiants/nouveau', Admin\EtudiantNouveau::class)->middleware('can:admin.etudiants')->name('etudiant.nouveau');
            Route::get('/etudiants/archives', Admin\EtudiantsArchives::class)->middleware('can:admin.etudiants')->name('etudiants.archives');
            Route::get('/etudiants/{student}', Admin\EtudiantFiche::class)->middleware('can:admin.etudiants')->name('etudiant');
            Route::get('/etudiants/{student}/dossier-pro', Etudiant\DossierPro::class)->middleware('can:admin.etudiants')->name('etudiant.dossier');
            Route::get('/etudiants/{student}/publications', Etudiant\Publications::class)->middleware('can:admin.etudiants')->name('etudiant.publications');
            Route::get('/formations', Admin\Formations::class)->middleware('can:admin.formations')->name('formations');
            Route::get('/seances', Admin\Seances::class)->middleware('can:admin.formations')->name('seances');
            Route::get('/seances/{seance}/appel', Formateur\Appel::class)->middleware('can:admin.formations')->name('appel');
            Route::get('/projets', Admin\Projets::class)->middleware('can:admin.projets')->name('projets');
            Route::get('/projets/nouveau', Admin\ProjetEditeur::class)->middleware('can:admin.projets')->name('projet.nouveau');
            Route::get('/projets/{project}/modifier', Admin\ProjetEditeur::class)->middleware('can:admin.projets')->name('projet.modifier');
            Route::get('/excellence', Gestion\Excellence::class)->middleware('can:admin.projets')->name('excellence');
            Route::get('/portfolios', Admin\Portfolios::class)->middleware('can:admin.etudiants')->name('portfolios');
            Route::get('/portfolios/{student}', Admin\PortfolioEtudiant::class)->middleware('can:admin.etudiants')->name('portfolio');
            Route::get('/dossiers-publications', Admin\DossiersPublications::class)->middleware('can:admin.etudiants')->name('dossiers');
            Route::get('/offres', Admin\Offres::class)->middleware('can:admin.etudiants')->name('offres');
            Route::get('/disponibilite', Admin\Disponibilite::class)->middleware('can:admin.projets')->name('disponibilite');
            Route::get('/finances', Admin\Finances::class)->middleware('can:admin.finances')->name('finances');
            Route::get('/paiements-en-ligne', Admin\PaiementsEnLigne::class)->middleware('can:admin.finances')->name('paiements-en-ligne');
            Route::get('/ventes-livres', Admin\Ventes::class)->middleware('can:admin.finances')->name('ventes');
            Route::get('/livraisons-livres', Admin\Livraisons::class)->middleware('can:admin.finances')->name('livraisons');
            Route::get('/statistiques-livres', Admin\LivresStats::class)->middleware('can:admin.finances')->name('livres-stats');
            Route::get('/bibliotheque', Admin\Bibliotheque::class)->middleware('can:admin.bibliotheque')->name('bibliotheque');
            Route::get('/demarrage', Admin\Demarrage::class)->middleware('can:admin.bibliotheque')->name('demarrage');
            Route::get('/bibliotheque/nouvelle', Admin\RessourceEditeur::class)->middleware('can:admin.bibliotheque')->name('ressource.nouvelle');
            Route::get('/bibliotheque/{resource}/modifier', Admin\RessourceEditeur::class)->middleware('can:admin.bibliotheque')->name('ressource.modifier');
            Route::get('/actualites', Admin\Actualites::class)->middleware('can:admin.actualites')->name('actualites');
            Route::get('/actualites/nouvelle', Admin\ActualiteEditeur::class)->middleware('can:admin.actualites')->name('actualite.nouvelle');
            Route::get('/actualites/{id}/modifier', Admin\ActualiteEditeur::class)->whereNumber('id')->middleware('can:admin.actualites')->name('actualite.modifier');
            Route::get('/evc-en-chiffres', Admin\Chiffres::class)->middleware('can:admin.dashboard')->name('chiffres');
            Route::get('/contacts', Admin\Contacts::class)->middleware('can:admin.messages')->name('contacts');
            Route::get('/whatsapp', Admin\WhatsappCentre::class)->middleware('can:admin.messages')->name('whatsapp');
            Route::get('/messages', Admin\Messages::class)->middleware('can:admin.messages')->name('messages');
            Route::get('/certificats', Admin\Certificats::class)->middleware('can:admin.certificats')->name('certificats');
            Route::get('/e-conventions', Admin\Conventions::class)->middleware('can:admin.certificats')->name('conventions');
            Route::get('/e-conventions/modele', [\App\Http\Controllers\ConventionController::class, 'modele'])->middleware('can:admin.certificats')->name('convention.modele');
            Route::get('/e-conventions/{convention}', Admin\ConventionFiche::class)->whereNumber('convention')->middleware('can:admin.certificats')->name('convention');
            Route::get('/utilisateurs', Admin\Utilisateurs::class)->middleware('can:admin.utilisateurs')->name('utilisateurs');
            Route::get('/audit', Admin\Audit::class)->middleware('can:admin.audit')->name('audit');
            Route::get('/parametres', Admin\Parametres::class)->middleware('can:admin.parametres')->name('parametres');
            Route::get('/webtv', Gestion\WebTv::class)->middleware('can:admin.webtv')->name('webtv');
            Route::get('/reco-60', Gestion\Reco::class)->middleware('can:admin.reco')->name('reco');
            Route::get('/reco-60/entreprises', Gestion\RecoEntreprises::class)->middleware('can:admin.reco')->name('reco.entreprises');
            Route::get('/reco-60/{project}', Gestion\RecoFiche::class)->middleware('can:admin.reco')->name('reco.fiche');
            Route::get('/quiz', Gestion\Quiz::class)->middleware('can:admin.qcm')->name('quiz');
            Route::get('/quiz/{quiz}', Gestion\QuizEditeur::class)->middleware('can:admin.qcm')->name('quiz.editeur');
        });

        /* ---------- Documents PDF ---------- */
        Route::get('/recus/livres/{achat}.pdf', [PdfController::class, 'bookReceipt'])->name('pdf.recu.livre');
        Route::get('/recus/{payment}.pdf', [PdfController::class, 'receipt'])->name('pdf.recu');
        Route::get('/certificats/{certificate}.pdf', [PdfController::class, 'certificate'])->name('pdf.certificat');
        Route::get('/attestation/{student}.pdf', [PdfController::class, 'attestation'])->name('pdf.attestation');
        Route::get('/e-convention/{convention}/convention.pdf', [\App\Http\Controllers\ConventionController::class, 'pdf'])->name('pdf.convention.remplie');
        Route::get('/e-convention/{convention}/fiche-de-notation.pdf', [\App\Http\Controllers\ConventionController::class, 'fiche'])->name('pdf.convention.fiche');
        Route::get('/e-convention/{convention}/validation.pdf', [\App\Http\Controllers\ConventionController::class, 'validation'])->name('pdf.convention');
        Route::get('/portfolio/{student}.pdf', [PdfController::class, 'portfolio'])->name('pdf.portfolio');
    });
});

/* Pages du site (en dernier : adresse /{page}) */
Route::get('/{page}', [PageController::class, 'show'])->whereIn('page', PageController::PAGES)->name('site.page');
