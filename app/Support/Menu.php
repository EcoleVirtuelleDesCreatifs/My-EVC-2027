<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Candidature;
use App\Models\ContactMessage;
use App\Models\Conversation;
use App\Models\Quiz;
use App\Models\RecoProject;
use App\Models\Resource;
use App\Models\User;

/** Menus de MY EVC par espace : groupes [libellé, [[route, libellé, icône, compteur]], replié ?]. */
class Menu
{
    public static function groups(User $u): array
    {
        $groups = match ($u->space()) {
            'etudiant' => self::etudiant($u),
            'formateur' => self::formateur($u),
            'entreprise' => self::entreprise(),
            default => self::admin($u),
        };
        $groups[0][1][] = ['myevc.notifications', 'Notifications', 'fa-bell', $u->unreadNotifications()->count()];

        return $groups;
    }

    public static function bottom(User $u): array
    {
        return match ($u->space()) {
            'etudiant' => LectureSeule::applies($u)
                ? [['etudiant.accueil', 'Accueil', 'fa-house-chimney'], ['etudiant.portfolio', 'Portfolio', 'fa-swatchbook'], ['myevc.messagerie', 'Messages', 'fa-message'], ['etudiant.certificat', 'Certificat', 'fa-award']]
                : [['etudiant.accueil', 'Accueil', 'fa-house-chimney'], ['etudiant.cours', 'Cours', 'fa-calendar-days'], ['etudiant.projets', 'Projets', 'fa-pen-nib'], ['myevc.messagerie', 'Messages', 'fa-message'], ['etudiant.bibliotheque', 'Biblio', 'fa-book-bookmark']],
            'formateur' => [['formateur.accueil', 'Accueil', 'fa-house-chimney'], ['formateur.seances', 'Séances', 'fa-calendar-days'], ['formateur.corrections', 'Corrections', 'fa-pen-to-square'], ['myevc.messagerie', 'Messages', 'fa-message']],
            'entreprise' => [['entreprise.accueil', 'Étudiant', 'fa-user-graduate'], ['entreprise.evaluation', 'Noter', 'fa-star'], ['entreprise.fiche', 'Entreprise', 'fa-building']],
            default => collect([['admin.dashboard', 'Accueil', 'fa-chart-pie', 'admin.dashboard'], ['admin.candidatures', 'Candidats', 'fa-user-plus', 'admin.candidatures'], ['admin.etudiants', 'Étudiants', 'fa-user-graduate', 'admin.etudiants'], ['admin.finances', 'Finances', 'fa-wallet', 'admin.finances']])
                ->filter(fn ($i) => $u->can($i[3]))->values()->all(),
        };
    }

    private static function etudiant(User $u): array
    {
        $s = $u->student;
        $fids = $s?->formations->pluck('id')->all() ?? [];
        $open = $s ? $s->assignments()->whereIn('status', Assignment::OPEN)->count() : 0;
        $got = $s ? $s->downloads()->pluck('resource_id') : collect();
        $new = Resource::visibleFor($fids)->where('created_at', '>=', now()->subDays(Resource::NEW_DAYS))->whereNotIn('id', $got)->count();
        $quiz = $s ? Quiz::visibleFor($fids)->with(['attempts' => fn ($q) => $q->where('student_id', $s->id)])->get()->filter(fn ($q) => $q->stateFor($s)[2])->count() : 0;
        $reco = $s && RecoProject::ouvertsPour($s->id)->isNotEmpty();   // masqué tant qu'aucune entreprise n'est attribuée
        $rapport = $s ? max(0, $s->formations->count() - $s->finalReports()->whereIn('formation_id', $fids)->whereIn('status', ['depose', 'valide'])->count()) : 0;

        $excellence = $s && \App\Livewire\Etudiant\Excellence::visible($s);
        $stage = $s && $s->formations->contains(fn ($f) => $s->stageRequis($f));
        $stageAFaire = $s ? $s->conventions->filter->attendEtudiant()->count() : 0;

        $flat = array_values(array_filter([['etudiant.accueil', 'Accueil', 'fa-house-chimney'], ['etudiant.cours', 'Mes cours', 'fa-calendar-days'], ['etudiant.projets', 'Mes projets', 'fa-pen-nib', $open],
            ['myevc.messagerie', 'Messages', 'fa-message', Conversation::unreadCount($u)], ['etudiant.paiements', 'Paiements', 'fa-credit-card']]));
        $formation = array_values(array_filter([['etudiant.demarrage', 'Outils de démarrage', 'fa-toolbox'], ['etudiant.quiz', 'Quiz', 'fa-list-check', $quiz], ['etudiant.webtv', 'Vidéos des cours', 'fa-tv'],
            $excellence ? ['etudiant.excellence', 'EVC Excellence', 'fa-trophy'] : null, $reco ? ['etudiant.reco', 'RECO 60', 'fa-hourglass-half'] : null, $stage ? ['etudiant.convention', 'E-convention', 'fa-file-contract', $stageAFaire] : null, ['etudiant.rapport', 'Rapport de fin', 'fa-file-signature', $rapport], ['etudiant.bibliotheque', 'Bibliothèque', 'fa-book-bookmark', $new]]));
        $vitrine = [['etudiant.portfolio', 'Mon portfolio', 'fa-swatchbook'], ['etudiant.publications', 'Mes publications', 'fa-images'], ['etudiant.dossier', 'Mon dossier pro', 'fa-id-card-clip'], ['etudiant.offres', 'Offres d’emploi', 'fa-briefcase'], ['etudiant.certificat', 'Certificat', 'fa-award']];

        if (LectureSeule::applies($u)) {
            $filter = fn ($items) => array_values(array_filter($items, fn ($i) => ! in_array($i[0], LectureSeule::HIDDEN_ROUTES, true)));
            $flat = $filter($flat);
            $formation = array_map(fn ($i) => $i[0] === 'etudiant.rapport' ? [$i[0], $i[1], $i[2]] : $i, $filter($formation));
        }

        return array_values(array_filter([
            ['', $flat, false],
            ['Ma formation', $formation, true],
            ['Ma vitrine', $vitrine, true],
            ['Plus', [['myevc.profil', 'Mon profil', 'fa-user']], true],
        ], fn ($g) => $g[1]));
    }

    private static function formateur(User $u): array
    {
        $fids = $u->taughtFormationIds();
        $pending = Assignment::where('status', 'soumis')->whereHas('project', fn ($q) => $q->whereIn('formation_id', $fids))->count();
        $reco = RecoProject::where('status', 'rendu')->whereIn('formation_id', $fids)->count();
        $hasReco = \App\Models\Formation::whereIn('id', $fids)->where('has_reco', true)->exists();

        return [
            ['', [['formateur.accueil', 'Accueil', 'fa-house-chimney'], ['formateur.seances', 'Séances et appel', 'fa-calendar-days'], ['formateur.corrections', 'Corrections', 'fa-pen-to-square', $pending],
                ['projets.echanges', 'Échanges projets', 'fa-comments'], ['myevc.messagerie', 'Messages', 'fa-message', Conversation::unreadCount($u)]], false],
            ['Pédagogie', array_values(array_filter([['formateur.excellence', 'EVC Excellence', 'fa-trophy', self::excellence($fids)], $hasReco ? ['formateur.reco', 'RECO 60', 'fa-hourglass-half', $reco] : null, ['formateur.quiz', 'Quiz', 'fa-list-check'], ['formateur.webtv', 'Web TV', 'fa-tv'],
                ['formateur.bibliotheque', 'Bibliothèque', 'fa-book-bookmark']])), true],
            ['Plus', [['myevc.profil', 'Mon profil', 'fa-user']], true],
        ];
    }

    /** Dépôts à contrôler, projets au jury, reports demandés et passages à noter. */
    private static function excellence(?array $fids = null): int
    {
        $f = fn ($q) => $q->when($fids !== null, fn ($w) => $w->whereIn('formation_id', $fids));

        return $f(\App\Models\StudioGroupe::whereIn('status', ['depose', 'jury']))->count()
            + $f(\App\Models\StudioIntensif::where(fn ($q) => $q->where('status', 'report_demande')->orWhere(fn ($w) => $w->where('status', 'convoque')->where('starts_at', '<', now()))))->count();
    }

    private static function entreprise(): array
    {
        return [
            ['', [['entreprise.accueil', 'Mon étudiant', 'fa-user-graduate'], ['entreprise.evaluation', 'Noter l’étudiant', 'fa-star'], ['entreprise.fiche', 'Mon entreprise', 'fa-building'], ['myevc.profil', 'Mon compte', 'fa-user']], false],
        ];
    }

    private static function admin(User $u): array
    {
        $groups = [
            ['', [
                ['admin.dashboard', 'Tableau de bord', 'fa-chart-pie', null, 'dashboard'],
                ['admin.chiffres', 'EVC en chiffres', 'fa-chart-column', null, 'dashboard'],
                ['admin.audience', 'Audience du site', 'fa-chart-line', null, 'dashboard'],
                ['admin.marketing', 'Marketing', 'fa-bullhorn', null, 'parametres'],
                ['myevc.messagerie', 'Messagerie', 'fa-message', fn () => Conversation::unreadCount($u), null],
            ], false],
            ['Admissions', [
                ['admin.candidatures', 'Préinscriptions', 'fa-user-plus', fn () => Candidature::saufAnciens()->whereIn('stage', ['recue', 'paiement'])->count() + Candidature::aEvaluer()->count(), 'candidatures'],
                ['admin.contacts', 'Contacts et relances', 'fa-address-book', null, 'messages'],
                ['admin.whatsapp', 'WhatsApp', 'fa-comment-dots', fn () => \App\Models\WhatsappMessage::nonLus(), 'messages'],
            ], true],
            ['Étudiants', [
                ['admin.etudiants', 'Étudiants', 'fa-user-graduate', null, 'etudiants'],
                ['admin.etudiants.terminees', 'Formations terminées', 'fa-user-check', null, 'etudiants'],
                ['admin.etudiants.archives', 'Comptes suspendus', 'fa-user-lock', null, 'etudiants'],
                ['admin.portfolios', 'Portfolios', 'fa-swatchbook', null, 'etudiants'],
                ['admin.dossiers', 'Dossiers et publications', 'fa-folder-open', null, 'etudiants'],
                ['admin.offres', 'Radar Job et offres', 'fa-satellite-dish', fn () => \App\Models\JobLead::aTrier()->count(), 'etudiants'],
            ], true],
            ['Pédagogie', [
                ['admin.projets', 'Projets', 'fa-palette', fn () => Assignment::where('status', 'soumis')->count(), 'projets'],
                ['projets.echanges', 'Échanges projets', 'fa-comments', null, 'projets'],
                ['admin.disponibilite', 'Disponibilité', 'fa-user-clock', null, 'projets'],
                ['admin.excellence', 'EVC Excellence', 'fa-trophy', fn () => self::excellence(), 'projets'],
                ['admin.reco', 'RECO 60', 'fa-hourglass-half', fn () => RecoProject::where('status', 'rendu')->count(), 'reco'],
                ['admin.quiz', 'Quiz', 'fa-list-check', null, 'qcm'],
                ['admin.webtv', 'Web TV', 'fa-tv', null, 'webtv'],
            ], true],
            ['Scolarité', [['admin.formations', 'Formations et sessions', 'fa-book-open', null, 'formations'], ['admin.seances', 'Séances', 'fa-calendar-days', null, 'formations'], ['admin.conventions', 'E-conventions', 'fa-file-contract', fn () => \App\Models\Convention::whereIn('status', \App\Models\Convention::A_TRAITER)->count(), 'certificats'], ['admin.certificats', 'Certificats', 'fa-award', null, 'certificats']], true],
            ['Finances', [['admin.finances', 'Finances', 'fa-wallet', null, 'finances'], ['admin.paiements-en-ligne', 'Paiements XPaye', 'fa-credit-card', fn () => \App\Models\OnlinePayment::where('status', 'a_verifier')->count(), 'finances'], ['admin.ventes', 'Ventes de livres', 'fa-cart-shopping', fn () => \App\Models\ResourcePurchase::where('status', 'en_attente')->count(), 'finances'], ['admin.livraisons', 'Livres à livrer', 'fa-truck', fn () => \App\Models\ResourcePurchase::where('delivery_status', 'a_preparer')->count(), 'finances'], ['admin.livres-stats', 'Statistiques des livres', 'fa-chart-simple', null, 'finances']], true],
            ['Contenus', [['admin.bibliotheque', 'Bibliothèque', 'fa-book-bookmark', null, 'bibliotheque'], ['admin.demarrage', 'Démarrage et classes', 'fa-toolbox', null, 'bibliotheque'], ['admin.actualites', 'Actualités', 'fa-newspaper', null, 'actualites'], ['admin.messages', 'Messages du site', 'fa-envelope', fn () => ContactMessage::whereNull('handled_at')->count(), 'messages']], true],
            ['Système', [['admin.utilisateurs', 'Utilisateurs et rôles', 'fa-shield-halved', null, 'utilisateurs'], ['admin.audit', 'Journal d\'audit', 'fa-fingerprint', null, 'audit'], ['admin.parametres', 'Paramètres', 'fa-gear', null, 'parametres']], true],
        ];

        return collect($groups)->map(function ($g) use ($u) {
            $g[1] = collect($g[1])->filter(fn ($i) => $i[4] === null || $u->can('admin.'.$i[4]))
                ->map(fn ($i) => [$i[0], $i[1], $i[2], $i[3] ? ($i[3])() : 0])->values()->all();

            return $g;
        })->filter(fn ($g) => $g[1])->values()->all();
    }
}
