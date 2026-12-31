<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Candidature;
use App\Models\Contact;
use App\Models\Formation;
use App\Models\JobLead;
use App\Models\News;
use App\Models\NewsletterSubscriber;
use App\Models\QuizAttempt;
use App\Models\RecoProject;
use App\Models\ResourcePurchase;
use App\Models\Seance;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Video;
use App\Services\RegistreService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** « L'EVC en chiffres » : ancienne plateforme et MY EVC réunies, chaque personne comptée une seule fois. */
class StatsGlobales
{
    public const CACHE = 'evc-en-chiffres-periodes';

    /** Années antérieures aux bases de données, complétées à la main : [2023 => ['apprenants' => 400, 'projets' => 900, 'certificats' => 60]]. */
    private const ANNEES = 'chiffres_annees';

    public static function tout(): array
    {
        return Cache::remember(self::CACHE, 600, fn () => self::calculer());
    }

    private static function calculer(): array
    {
        $noms = Formation::orderBy('position')->pluck('short_name', 'code')->all();
        $actuels = Student::with('user:id,email', 'enrollments.formation:id,code')->get();
        $personnes = [];
        foreach ($actuels as $s) {
            $personnes[mb_strtolower(trim((string) $s->user?->email)) ?: 's'.$s->id] = ['f' => $s->enrollments->pluck('formation.code')->filter()->all(), 'p' => array_filter([Pays::nom($s->country), Pays::nom($s->nationality)]), 'actif' => $s->status === 'actif', 'm' => $s->created_at?->format('Y-m')];
        }
        foreach (Contact::origine('ancien_etudiant')->get() as $c) {
            $p = &$personnes[$c->email];
            $p = ['f' => array_unique(array_merge($p['f'] ?? [], (array) $c->formations)), 'p' => array_unique(array_merge($p['p'] ?? [], array_filter([$c->country]))), 'actif' => $p['actif'] ?? false,
                'm' => min(array_filter([$p['m'] ?? null, $c->contacted_at?->format('Y-m')]) ?: [null])];   // première inscription connue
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
        $vide = ['DG' => 0, 'CM' => 0, 'autres' => 0];
        $mois = $detailMois = [];
        foreach (config('historique.mois') as $m => $t) {
            foreach (['DG', 'CM'] as $i => $code) {
                $mois[$m] = ($mois[$m] ?? $vide);
                $mois[$m][$code] = $t[$i];
                $detailMois[$m][$code] = ['total' => $t[$i], 'valides' => config('historique.valides')[$m][$i] ?? 0, 'afaire' => 0];
            }
        }
        foreach (Assignment::join('projects', 'projects.id', '=', 'assignments.project_id')->join('formations', 'formations.id', '=', 'projects.formation_id')->toBase()->get(['formations.code as c', 'assignments.status as s', 'assignments.created_at as d']) as $l) {
            $m = substr((string) $l->d, 0, 7);
            $mois[$m] ??= $vide;
            $mois[$m][in_array($l->c, ['DG', 'CM'], true) ? $l->c : 'autres']++;
            $detailMois[$m][$l->c] ??= ['total' => 0, 'valides' => 0, 'afaire' => 0];
            $detailMois[$m][$l->c]['total']++;
            $l->s === 'valide' && $detailMois[$m][$l->c]['valides']++;
            $l->s === 'afaire' && $detailMois[$m][$l->c]['afaire']++;
        }
        $suite = fn (array $x, $vide) => collect(range(min(35, (int) Carbon::parse(min(array_keys($x) ?: [now()->format('Y-m')]).'-01')->diffInMonths(now()->startOfMonth())), 0))
            ->mapWithKeys(fn ($i) => [$m = now()->startOfMonth()->subMonths($i)->format('Y-m') => $x[$m] ?? $vide]);
        $parMois = fn ($dates) => collect($dates)->filter()->countBy(fn ($d) => substr((string) $d, 0, 7))->all();
        $inscriptions = $parMois(Candidature::toBase()->pluck('created_at'));
        $activite = [
            'preinscriptions' => $inscriptions,
            'seances' => $parMois(Seance::where('starts_at', '<', now())->where('cancelled', false)->toBase()->pluck('starts_at')),
            'quiz' => $parMois(QuizAttempt::whereNotNull('submitted_at')->toBase()->pluck('submitted_at')),
            'reco' => $parMois(RecoProject::toBase()->pluck('created_at')),
            'videos' => $parMois(Video::toBase()->pluck('created_at')),
            'offres' => $parMois(JobLead::toBase()->pluck('created_at')),
            'articles' => $parMois(News::published()->toBase()->pluck('published_at')),
            'livres' => ResourcePurchase::where('status', 'valide')->toBase()->get(['created_at', 'quantity'])->groupBy(fn ($v) => substr((string) $v->created_at, 0, 7))->map(fn ($g) => (int) $g->sum('quantity'))->all(),
        ];

        return ['noms' => $noms, 'detailMois' => $detailMois, 'activite' => $activite,
            'personnes' => $personnes->map(fn ($p) => ['m' => $p['m'] ?? null, 'f' => $detail($p['f']), 'p' => array_values($p['p'])])->values()->all(),
            'certificatsMois' => $certificats->map(fn ($c) => ['m' => $c['delivre_le'] ? Carbon::parse($c['delivre_le'])->format('Y-m') : null, 'f' => trim($c['formation']) ?: 'Autre'])->all(),
            'etudiants' => $personnes->count(), 'actifs' => Student::actifs()->count(), 'pays' => $pays, 'formations' => $formations,
            'projets' => $formations->sum('total'), 'valides' => $formations->sum('valides'), 'encours' => $formations->sum('encours'), 'afaire' => $formations->sum('afaire'), 'anciens' => array_sum(array_map('array_sum', config('historique.projets'))),
            'preinscriptions' => Candidature::count(), 'programmes' => Contact::origine('programme')->count(), 'abonnes' => NewsletterSubscriber::actifs()->count(),
            'certificats' => $certificats->count(), 'certificatsParFormation' => $certificats->countBy(fn ($c) => trim($c['formation']) ?: 'Autre')->sortDesc(), 'mois' => $suite($mois, ['DG' => 0, 'CM' => 0, 'autres' => 0]), 'inscriptionsParMois' => $suite($inscriptions, 0),
            'inscrits' => count(Inscrits::ids()), 'sansCompte' => Candidature::sansCompte()->count(), 'quiz' => QuizAttempt::whereNotNull('submitted_at')->count(), 'videos' => Video::count(), 'articles' => News::published()->count(), 'lecteurs' => (int) News::sum('views'),
            'offres' => JobLead::count(), 'livres' => (int) ResourcePurchase::where('status', 'valide')->sum('quantity'), 'seances' => Seance::where('starts_at', '<', now())->where('cancelled', false)->count(), 'reco' => RecoProject::count()];
    }

    /** Bilan de l'école depuis 2022 : chiffres communiqués, complétés par ce que MY EVC enregistre ensuite. */
    public static function ecole(): array
    {
        $x = self::tout();
        $e = config('historique.ecole');
        $pays = collect($e['continents'])->flatten();

        return ['depuis' => $e['depuis'], 'apprenants' => self::apprenants(),
            'pays' => $pays->count(), 'continents' => $e['continents'],
            'projets' => $x['projets'] + array_sum(array_map(fn ($a) => max(0, $a['projets'] - $a['projetsLus']), self::annees())), 'certificats' => max($x['certificats'], array_sum(array_column(self::annees(), 'certificats')))];
    }

    private static function apprenants(): int
    {
        $e = config('historique.ecole');

        return $e['apprenants'] + collect(self::tout()['personnes'])->filter(fn ($p) => $p['m'] > $e['arrete'])->count();
    }

    /** Une ligne par année. Un nombre saisi à la main remplace le nombre lu ; null = année sans donnée. */
    public static function annees(): array
    {
        $saisies = self::saisies();
        $l = [];
        for ($a = (int) now()->year; $a >= config('historique.ecole.depuis'); $a--) {
            $s = self::somme(fn ($m) => str_starts_with((string) $m, $a.'-'));
            $lu = fn ($k, $v) => isset($saisies[$a][$k]) ? (int) $saisies[$a][$k] : ($v ?: null);
            $l[$a] = ['apprenants' => $lu('apprenants', $s['etudiants']), 'projets' => $lu('projets', $s['projets']), 'projetsLus' => $s['projets'], 'valides' => $s['valides'] ?: null,
                'preinscriptions' => $s['preinscriptions'] ?: null, 'certificats' => $lu('certificats', $s['certificats']), 'saisie' => ! empty($saisies[$a])];
        }

        // Les apprenants sans année connue vont dans l'année prévue, sauf si son total a été écrit à la main.
        $reste = config('historique.ecole.reste');
        if (! isset($saisies[$reste]['apprenants'])) {
            $l[$reste]['apprenants'] += max(0, self::apprenants() - array_sum(array_column($l, 'apprenants')));
        }

        return $l;
    }

    public static function saisies(): array
    {
        return (array) json_decode((string) Setting::get(self::ANNEES, '{}'), true);
    }

    public static function saisir(int $annee, array $valeurs): void
    {
        $s = self::saisies();
        $s[$annee] = array_filter($valeurs, fn ($v) => $v !== null);
        Setting::put(self::ANNEES, json_encode(array_filter($s)));
    }

    /** Clé d'adresse (tout, 3m, 6m, 2026, 2026-12) => [libellé, premier mois, dernier mois]. Une clé inconnue rend « tout ». */
    public static function bornes(string $cle): array
    {
        $ce = now()->startOfMonth();
        $nom = fn (Carbon $d) => $d->translatedFormat('F Y');
        if (in_array($cle, ['3m', '6m'], true)) {
            $de = $ce->copy()->subMonths((int) $cle - 1);

            return [$cle, 'De '.$nom($de).' à '.$nom($ce), $de->format('Y-m'), $ce->format('Y-m')];
        }
        if (preg_match('/^(20\d\d)-(0[1-9]|1[0-2])$/', $cle) && $cle <= $ce->format('Y-m')) {
            return [$cle, ucfirst($nom(Carbon::parse($cle.'-01'))), $cle, $cle];
        }
        if (preg_match('/^20\d\d$/', $cle) && $cle >= config('historique.ecole.depuis') && $cle <= $ce->year) {
            return [$cle, 'Année '.$cle, $cle.'-01', $cle.'-12'];
        }

        return ['tout', 'Depuis '.config('historique.ecole.depuis'), null, null];
    }

    /** Tous les chiffres d'une période, avec ceux de la période précédente de même durée quand elle est couverte. */
    public static function periode(string $cle): array
    {
        [$cle, $libelle, $de, $a] = self::bornes($cle);
        $dans = fn ($de, $a) => fn ($m) => $de === null || ($m !== null && $m >= $de && $m <= $a);
        $r = ['cle' => $cle, 'libelle' => $libelle, 'de' => $de, 'a' => $a, 'avant' => null] + self::somme($dans($de, $a));
        if ($cle === 'tout') {
            $r['certificats'] = self::ecole()['certificats'];   // années d'avant le registre comprises
        } elseif (strlen($cle) === 4) {
            $an = self::annees()[(int) $cle];
            $r = ['etudiants' => (int) $an['apprenants'], 'projets' => (int) $an['projets'], 'certificats' => (int) $an['certificats']] + $r;
        }
        $debut = array_key_first(config('historique.mois'));
        if ($de && strlen($cle) !== 4) {
            $n = (int) Carbon::parse($de.'-01')->diffInMonths(Carbon::parse($a.'-01')) + 1;
            [$de2, $a2] = [Carbon::parse($de.'-01')->subMonths($n)->format('Y-m'), Carbon::parse($de.'-01')->subMonth()->format('Y-m')];
            $r['avant'] = $de2 >= $debut ? self::somme($dans($de2, $a2)) : null;
        }

        // Graphique : toute l'année choisie, sinon la suite des mois connus, la période étant mise en avant.
        $x = self::tout();
        $r['courbe'] = strlen($cle) === 4 && $cle !== 'tout'
            ? collect(range(1, $cle == now()->year ? now()->month : 12))->mapWithKeys(fn ($i) => [$m = $cle.'-'.sprintf('%02d', $i) => $x['mois'][$m] ?? ['DG' => 0, 'CM' => 0, 'autres' => 0]])
            : ($de && $de < $x['mois']->keys()->first() ? collect([$de => ['DG' => 0, 'CM' => 0, 'autres' => 0]]) : collect())->union($x['mois']);

        return $r;
    }

    private static function somme(\Closure $dans): array
    {
        $x = self::tout();
        $formations = [];
        foreach ($x['detailMois'] as $m => $codes) {
            foreach ($dans($m) ? $codes : [] as $c => $v) {
                foreach ($v as $k => $n) {
                    $formations[$c][$k] = ($formations[$c][$k] ?? 0) + $n;
                }
            }
        }
        $gens = collect($x['personnes'])->filter(fn ($p) => $dans($p['m']));
        $certificats = collect($x['certificatsMois'])->filter(fn ($c) => $dans($c['m']));
        $lignes = collect($x['noms'])->map(fn ($nom, $c) => ['code' => $c, 'nom' => $nom, 'etudiants' => $gens->filter(fn ($p) => in_array($c, $p['f'], true))->count()] + ($formations[$c] ?? ['total' => 0, 'valides' => 0, 'afaire' => 0]))
            ->map(fn ($f) => $f + ['encours' => $f['total'] - $f['valides'] - $f['afaire']])->filter(fn ($f) => $f['etudiants'] || $f['total'])->sortByDesc('total')->values();

        return ['formations' => $lignes, 'projets' => $lignes->sum('total'), 'valides' => $lignes->sum('valides'), 'etudiants' => $gens->count(), 'pays' => $gens->flatMap(fn ($p) => $p['p'])->countBy()->sortDesc(),
            'certificats' => $certificats->count(), 'certificatsParFormation' => $certificats->countBy('f')->sortDesc()]
            + array_map(fn ($serie) => array_sum(array_filter($serie, $dans, ARRAY_FILTER_USE_KEY)), $x['activite']);
    }
}
