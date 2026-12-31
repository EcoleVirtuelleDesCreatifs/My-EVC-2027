<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Candidature;
use App\Models\Contact;
use App\Models\Formation;
use App\Models\NewsletterSubscriber;
use App\Models\RecoProject;
use App\Models\Seance;
use App\Models\Student;
use App\Services\RegistreService;
use Illuminate\Support\Facades\Cache;

/** « L'EVC en chiffres » : ancienne plateforme et MY EVC réunies, chaque personne comptée une seule fois. */
class StatsGlobales
{
    public static function tout(): array
    {
        return Cache::remember('evc-en-chiffres', 600, fn () => self::calculer());
    }

    private static function calculer(): array
    {
        $noms = Formation::orderBy('position')->pluck('short_name', 'code')->all();
        $actuels = Student::with('user:id,email', 'enrollments.formation:id,code')->get();
        $personnes = [];
        foreach ($actuels as $s) {
            $personnes[mb_strtolower(trim((string) $s->user?->email)) ?: 's'.$s->id] = ['f' => $s->enrollments->pluck('formation.code')->filter()->all(), 'p' => array_filter([Pays::nom($s->country), Pays::nom($s->nationality)]), 'actif' => $s->status === 'actif'];
        }
        foreach (Contact::origine('ancien_etudiant')->get() as $c) {
            $p = &$personnes[$c->email];
            $p = ['f' => array_unique(array_merge($p['f'] ?? [], (array) $c->formations)), 'p' => array_unique(array_merge($p['p'] ?? [], array_filter([$c->country]))), 'actif' => $p['actif'] ?? false];
            unset($p);
        }
        $personnes = collect($personnes);

        // Une formation combinée (PERSO…) suit le design et le community : l'étudiant compte dans les deux.
        $detail = fn (array $codes) => collect($codes)->flatMap(fn ($c) => str_starts_with($c, 'PERSO') ? ['DG', 'CM'] : [$c])->unique()->values()->all();
        $projets = [];
        foreach (config('historique.projets') as $code => [$valides, $deposes, $refuses]) {
            $projets[$code] = ['valides' => $valides, 'encours' => $deposes, 'afaire' => 0, 'refuses' => $refuses];
        }
        foreach (Assignment::join('projects', 'projects.id', '=', 'assignments.project_id')->join('formations', 'formations.id', '=', 'projects.formation_id')->toBase()
            ->selectRaw('formations.code as c, assignments.status as s, count(*) as n')->groupBy('c', 's')->get() as $l) {
            $projets[$l->c] ??= ['valides' => 0, 'encours' => 0, 'afaire' => 0, 'refuses' => 0];
            $projets[$l->c][match ($l->s) { 'valide' => 'valides', 'afaire' => 'afaire', default => 'encours' }] += $l->n;
        }
        $formations = collect($noms)->map(function ($nom, $code) use ($personnes, $projets, $detail) {
            $p = $projets[$code] ?? ['valides' => 0, 'encours' => 0, 'afaire' => 0, 'refuses' => 0];

            return ['nom' => $nom, 'code' => $code, 'etudiants' => $personnes->filter(fn ($x) => in_array($code, $detail($x['f']), true))->count(),
                'actifs' => $personnes->filter(fn ($x) => $x['actif'] && in_array($code, $detail($x['f']), true))->count()] + $p + ['total' => array_sum($p)];
        })->filter(fn ($f) => $f['etudiants'] || $f['total'])->sortByDesc('total')->values();

        $pays = $personnes->flatMap(fn ($x) => $x['p'])->countBy()->sortDesc();
        $certificats = rescue(fn () => collect(app(RegistreService::class)->delivres()['documents'] ?? [])->where('statut', 'publie')->values(), collect(), false);

        // Projets par mois : premier dépôt sur l'ancienne plateforme, puis attribution sur MY EVC.
        $mois = [];
        foreach (config('historique.mois') as $m => [$dg, $cm]) {
            $mois[$m] = ['DG' => $dg, 'CM' => $cm, 'autres' => 0];
        }
        foreach (Assignment::join('projects', 'projects.id', '=', 'assignments.project_id')->join('formations', 'formations.id', '=', 'projects.formation_id')->toBase()->get(['formations.code as c', 'assignments.created_at as d']) as $l) {
            $m = substr((string) $l->d, 0, 7);
            $mois[$m] ??= ['DG' => 0, 'CM' => 0, 'autres' => 0];
            $mois[$m][in_array($l->c, ['DG', 'CM'], true) ? $l->c : 'autres']++;
        }
        $suite = fn (array $x, $vide) => collect(range(min(13, (int) \Illuminate\Support\Carbon::parse(min(array_keys($x) ?: [now()->format('Y-m')]).'-01')->diffInMonths(now()->startOfMonth())), 0))
            ->mapWithKeys(fn ($i) => [$m = now()->startOfMonth()->subMonths($i)->format('Y-m') => $x[$m] ?? $vide]);
        $inscriptions = Candidature::toBase()->pluck('created_at')->countBy(fn ($d) => substr((string) $d, 0, 7))->all();

        return ['etudiants' => $personnes->count(), 'actifs' => Student::actifs()->count(), 'pays' => $pays, 'formations' => $formations,
            'projets' => $formations->sum('total'), 'valides' => $formations->sum('valides'), 'encours' => $formations->sum('encours'), 'afaire' => $formations->sum('afaire'), 'anciens' => array_sum(array_map('array_sum', config('historique.projets'))),
            'preinscriptions' => Candidature::count(), 'programmes' => Contact::origine('programme')->count(), 'abonnes' => NewsletterSubscriber::actifs()->count(),
            'certificats' => $certificats->count(), 'certificatsParFormation' => $certificats->countBy(fn ($c) => trim($c['formation']) ?: 'Autre')->sortDesc(), 'mois' => $suite($mois, ['DG' => 0, 'CM' => 0, 'autres' => 0]), 'inscriptionsParMois' => $suite($inscriptions, 0),
            'inscrits' => count(Inscrits::ids()), 'sansCompte' => Candidature::sansCompte()->count(), 'quiz' => \App\Models\QuizAttempt::whereNotNull('submitted_at')->count(), 'videos' => \App\Models\Video::count(), 'articles' => \App\Models\News::published()->count(), 'lecteurs' => (int) \App\Models\News::sum('views'),
            'offres' => \App\Models\JobLead::count(), 'livres' => (int) \App\Models\ResourcePurchase::where('status', 'valide')->sum('quantity'), 'seances' => Seance::where('starts_at', '<', now())->where('cancelled', false)->count(), 'reco' => RecoProject::count()];
    }
}
