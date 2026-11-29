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
        $actifs = Student::where('status', 'actif')->count();
        $aTraiter = Candidature::whereIn('stage', ['recue', 'paiement'])->count();
        // Agrégats coûteux mis en cache 60 s : la page reste fluide à chaque navigation.
        $caisse = $u->can('admin.finances')
            ? cache()->remember('dash:caisse', 60, fn () => app(\App\Services\CashService::class)->summary(now()->startOfMonth(), now()->endOfMonth()))
            : null;
        $aValider = Assignment::where('status', 'soumis')->count();
        $etats = $u->can('admin.projets') ? cache()->remember('dash:dispo', 60, fn () => $dispo->summary()) : null;
        $candidatures = Candidature::with('files')->latest()->take(6)->get();
        // Uniquement les étudiants ayant au moins une échéance échue : l'imputation reste en PHP (calcul en cascade).
        $retards = $u->can('admin.finances')
            ? Student::with('user', 'schedules', 'payments')->where('status', 'actif')
                ->whereHas('schedules', fn ($q) => $q->where('due_on', '<', now()->startOfDay()))->get()
                ->map(fn ($s) => ['s' => $s, 'late' => $s->scheduleRows()->filter(fn ($x) => $x->remaining() > 0 && $x->due_on->endOfDay()->isPast())->sum(fn ($x) => $x->remaining())])
                ->filter(fn ($r) => $r['late'] > 0)->sortByDesc('late')
            : collect();
        $today = Seance::with('formation', 'trainer')->whereDate('starts_at', today())->orderBy('starts_at')->get();

        // Entonnoir d'admission : répartition des candidatures par étape.
        $pipeline = $u->can('admin.candidatures')
            ? Candidature::selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage')
            : collect();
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

        // Bandeau « À traiter » : chiffres transformés en actions concrètes.
        $actions = collect([
            $u->can('admin.candidatures') ? ['fa-user-plus', Candidature::where('stage', 'recue')->count(), 'dossier(s) à qualifier', route('admin.candidatures', ['etape' => 'recue'])] : null,
            $u->can('admin.candidatures') ? ['fa-money-bill-wave', Candidature::where('stage', 'paiement')->count(), '1er(s) versement(s) à confirmer', route('admin.candidatures', ['etape' => 'paiement'])] : null,
            $u->can('admin.projets') ? ['fa-pen-to-square', $aValider, 'projet(s) à valider', route('admin.projets')] : null,
            $u->can('admin.qcm') ? ['fa-list-check', \App\Models\Quiz::where('published', false)->count(), 'quiz à publier', route('admin.quiz')] : null,
            $u->can('admin.formations') ? ['fa-calendar-days', Seance::whereBetween('starts_at', [now()->startOfWeek(), now()->endOfWeek()])->count(), 'séance(s) planifiée(s) cette semaine', route('admin.seances')] : null,
            $u->can('admin.etudiants') ? ['fa-briefcase', \App\Models\JobApplication::where('status', 'envoyee')->count(), 'candidature(s) d’offres à examiner', route('admin.offres')] : null,
            $u->can('admin.messages') ? ['fa-envelope', \App\Models\ContactMessage::whereNull('handled_at')->count(), 'message(s) du site en attente', route('admin.messages')] : null,
            $u->can('admin.finances') ? ['fa-hourglass-half', $retards->count(), 'étudiant(s) en retard de paiement', route('admin.finances', ['vue' => 'retards'])] : null,
        ])->filter();

        return $this->page('livewire.admin.dashboard', compact('actifs', 'aTraiter', 'caisse', 'aValider', 'etats', 'candidatures', 'retards', 'today', 'actions', 'pipeline', 'activites', 'connexions', 'enLigneIds') + ['masquer' => session('masquer_montants', false)],
            'Tableau de bord', 'Administration · '.ucfirst(now()->translatedFormat('l j F Y')));
    }
}
