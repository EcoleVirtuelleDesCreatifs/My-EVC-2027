<?php

namespace App\Livewire\Admin;

use App\Livewire\Page;
use App\Models\Assignment;
use App\Models\Candidature;
use App\Models\Seance;
use App\Models\Student;
use App\Services\AvailabilityService;

class Dashboard extends Page
{
    /** Masquage des montants (session) : œil dans le bandeau de pilotage. */
    public function basculerMontants(): void
    {
        session()->put('masquer_montants', ! session('masquer_montants', false));
    }

    public function render(AvailabilityService $dispo)
    {
        $u = auth()->user();
        $actifs = Student::actifs()->count();
        $aTraiter = Candidature::saufAnciens()->whereIn('stage', ['recue', 'paiement'])->count();
        // Agrégats coûteux mis en cache 60 s : la page reste fluide à chaque navigation.
        $caisse = $u->can('admin.finances')
            ? cache()->remember('dash:caisse', 60, fn () => app(\App\Services\CashService::class)->summary(now()->startOfMonth(), now()->endOfMonth()))
            : null;
        $aValider = Assignment::where('status', 'soumis')->count();
        $etats = $u->can('admin.projets') ? cache()->remember('dash:dispo', 60, fn () => $dispo->summary()) : null;
        $candidatures = Candidature::sansCompte()->with('files')->latest()->take(6)->get();
        $sansCompte = Candidature::sansCompte()->count();
        // Uniquement les étudiants ayant au moins une échéance échue : l'imputation reste en PHP (calcul en cascade).
        $retards = $u->can('admin.finances')
            ? Student::debiteurs()->with('user', 'schedules', 'payments')->where('status', 'actif')
                ->whereHas('schedules', fn ($q) => $q->where('due_on', '<', now()->startOfDay()))->get()
                ->map(fn ($s) => ['s' => $s, 'late' => $s->scheduleRows()->filter(fn ($x) => $x->remaining() > 0 && $x->due_on->endOfDay()->isPast())->sum(fn ($x) => $x->remaining())])
                ->filter(fn ($r) => $r['late'] > 0)->sortByDesc('late')
            : collect();
        $today = Seance::with('formation', 'trainer')->whereDate('starts_at', today())->orderBy('starts_at')->get();

        // Entonnoir d'admission : jalons réels (candidatures + comptes/versements étudiants).
        $pipeline = $u->can('admin.candidatures') ? collect([
            'recue' => Candidature::count(),
            'eligible' => Candidature::whereIn('stage', ['eligible', 'test', 'paiement', 'activee'])->count(),
            'test' => Candidature::whereNotNull('saop_submitted_at')->count(),
            'paiement' => \App\Models\Payment::distinct()->count('student_id'),
            'activee' => Student::whereHas('user', fn ($q) => $q->whereNotNull('email_verified_at'))->count(),
        ]) : collect();
        $activites = $u->can('admin.audit')
            ? \App\Models\AuditLog::with('user')->latest('created_at')->take(7)->get()
            : collect();

        // Étudiants connectés : session active < 15 min = « en ligne », sinon dernière connexion connue.
        $enLigneIds = collect();
        $connexions = collect();
        if ($u->can('admin.etudiants')) {
            $enLigneIds = \Illuminate\Support\Facades\DB::table('sessions')->whereNotNull('user_id')
                ->where('last_activity', '>=', now()->subMinutes(15)->getTimestamp())->pluck('user_id')->unique();
            $connexions = Student::with('user')->where('status', 'actif')
                ->whereHas('user', fn ($q) => $q->whereNotNull('last_login_at'))->get()
                ->sortByDesc(fn ($s) => [$enLigneIds->contains($s->user_id), $s->user->last_login_at?->getTimestamp() ?? 0])
                ->take(10);
        }

        // Audience du site vitrine : « en ligne » en direct, agrégats mis en cache 60 s.
        $enLigneVisiteurs = \App\Models\SiteVisit::enLigne();
        [$audience, $topPays, $topVilles, $topPages] = cache()->remember('dash:audience', 60, function () {
            $semaine = fn () => \App\Models\SiteVisit::where('created_at', '>=', now()->subDays(7));

            return [
                [
                    'jour' => \App\Models\SiteVisit::whereDate('created_at', today())->count(),
                    'visiteurs_jour' => \App\Models\SiteVisit::whereDate('created_at', today())->distinct('visitor')->count('visitor'),
                    'semaine' => $semaine()->count(),
                ],
                $semaine()->whereNotNull('country')
                    ->selectRaw('country, country_code, count(*) as n')->groupBy('country', 'country_code')
                    ->orderByDesc('n')->take(5)->get(),
                $semaine()->whereNotNull('city')
                    ->selectRaw('city, country_code, count(*) as n')->groupBy('city', 'country_code')
                    ->orderByDesc('n')->take(5)->get(),
                $semaine()->selectRaw('path, count(*) as n')->groupBy('path')
                    ->orderByDesc('n')->take(6)->get(),
            ];
        });

        // Bandeau « À traiter » : chiffres transformés en actions concrètes.
        $actions = collect([
            $u->can('admin.candidatures') ? ['fa-user-plus', Candidature::saufAnciens()->where('stage', 'recue')->count(), 'dossier(s) à qualifier', route('admin.candidatures', ['etape' => 'recue'])] : null,
            $u->can('admin.candidatures') ? ['fa-money-bill-wave', Candidature::admission()->where('stage', 'paiement')->count(), 'compte(s) à activer après versement', route('admin.candidatures', ['etape' => 'paiement'])] : null,
            $u->can('admin.projets') ? ['fa-pen-to-square', $aValider, 'projet(s) à valider', route('admin.projets')] : null,
            $u->can('admin.qcm') ? ['fa-list-check', \App\Models\Quiz::where('published', false)->count(), 'quiz à publier', route('admin.quiz')] : null,
            $u->can('admin.formations') ? ['fa-calendar-days', Seance::whereBetween('starts_at', [now()->startOfWeek(), now()->endOfWeek()])->count(), 'séance(s) planifiée(s) cette semaine', route('admin.seances')] : null,
            $u->can('admin.etudiants') ? ['fa-briefcase', \App\Models\JobApplication::where('status', 'envoyee')->count(), 'candidature(s) d’offres à examiner', route('admin.offres')] : null,
            $u->can('admin.messages') ? ['fa-envelope', \App\Models\ContactMessage::whereNull('handled_at')->count(), 'message(s) du site en attente', route('admin.messages')] : null,
            $u->can('admin.finances') ? ['fa-hourglass-half', $retards->count(), 'étudiant(s) en retard de paiement', route('admin.finances', ['vue' => 'retards'])] : null,
        ])->filter();

        $globales = \App\Support\StatsGlobales::tout();

        return $this->page('livewire.admin.dashboard', ['globales' => $globales] + compact('actifs', 'aTraiter', 'caisse', 'aValider', 'etats', 'candidatures', 'sansCompte', 'retards', 'today', 'actions', 'pipeline', 'activites', 'connexions', 'enLigneIds', 'enLigneVisiteurs', 'audience', 'topPays', 'topVilles', 'topPages') + ['masquer' => session('masquer_montants', false)],
            'Tableau de bord', 'Administration · '.ucfirst(now()->translatedFormat('l j F Y')));
    }
}
