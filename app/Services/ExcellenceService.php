<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Convention;
use App\Models\Enrollment;
use App\Models\ExcellenceDossier;
use App\Models\Formation;
use App\Models\Promotion;
use App\Models\Quiz;
use App\Models\Student;
use App\Models\StudioGroupe;
use App\Models\StudioIntensif;
use App\Models\StudioMembre;
use App\Models\User;
use App\Notifications\Avis;
use App\Support\Excellence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Programme EVC Excellence : attribution des groupes, jury, Studio Intensif, suivi et décision. */
class ExcellenceService
{
    /* ---------- Studio Creative ---------- */

    /** Étudiants à placer : en formation, sans groupe en cours ni Studio déjà validé dans cette formation. */
    public function aPlacer(int $formationId, int $promotionId): Collection
    {
        $pris = StudioMembre::with('groupe')->whereHas('groupe', fn ($q) => $q->where('formation_id', $formationId))->get()
            ->filter(fn ($m) => $m->groupe->status !== 'evalue' || $m->valide())->pluck('student_id');

        return $this->inscrits($formationId, $promotionId)->whereNotIn('id', $pris)->values();
    }

    /** Étudiants actifs, en cours dans cette formation et cette session. */
    public function inscrits(int $formationId, int $promotionId): Collection
    {
        return Student::with('user')->where('status', 'actif')->whereDoesntHave('user', fn ($u) => $u->where('status', 'suspendu'))
            ->whereHas('enrollments', fn ($q) => $q->where('formation_id', $formationId)->where('status', 'en_cours')
                ->where(fn ($w) => $w->where('promotion_id', $promotionId)->orWhere(fn ($x) => $x->whereNull('promotion_id')->where('students.promotion_id', $promotionId))))
            ->get()->sortBy('user.name')->values();
    }

    public function creerGroupe(Formation $f, Promotion $p, ?string $nom, ?string $projet, ?string $brief, ?string $due): StudioGroupe
    {
        return StudioGroupe::create(['formation_id' => $f->id, 'promotion_id' => $p->id, 'nom' => $nom ?: $this->nomSuivant($f->id, $p->id), 'projet' => $projet ?: null, 'brief' => $brief ?: null, 'due_on' => $due ?: null]);
    }

    private function nomSuivant(int $formationId, int $promotionId): string
    {
        $noms = StudioGroupe::where('formation_id', $formationId)->where('promotion_id', $promotionId)->pluck('nom')->all();
        for ($i = 1; in_array('Groupe '.$i, $noms, true); $i++);

        return 'Groupe '.$i;
    }

    /** Répartition au sort, en groupes équilibrés : jamais un groupe d'une seule personne si on peut l'éviter. */
    public function repartir(Formation $f, Promotion $p, int $taille, ?string $projet, ?string $brief, ?string $due): Collection
    {
        $etudiants = $this->aPlacer($f->id, $p->id)->shuffle()->values();
        if ($etudiants->isEmpty()) {
            throw ValidationException::withMessages(['repartition' => 'Tous les étudiants de cette session ont déjà un groupe.']);
        }
        $n = max(1, (int) round($etudiants->count() / $taille));

        return DB::transaction(function () use ($etudiants, $n, $f, $p, $projet, $brief, $due) {
            $groupes = collect(range(1, $n))->map(fn () => $this->creerGroupe($f, $p, null, $projet, $brief, $due));
            $etudiants->each(fn ($s, $i) => $groupes[$i % $n]->membres()->create(['student_id' => $s->id]));
            AuditLog::record('Studio Creative : répartition automatique', $f->code.' — '.$p->name.' — '.$etudiants->count().' étudiant(s), '.$n.' groupe(s)');
            DB::afterCommit(fn () => $groupes->each(fn ($g) => $g->load('membres.student.user')->membres->each(fn ($m) => $this->annoncerGroupe($m, $g))));

            return $groupes;
        });
    }

    /** Place un étudiant, ou le déplace depuis un autre groupe encore ouvert. */
    public function placer(StudioGroupe $g, Student $s): void
    {
        $this->verifierOuvert($g);
        abort_unless($this->inscrits($g->formation_id, $g->promotion_id)->contains('id', $s->id), 422);
        $m = DB::transaction(function () use ($g, $s) {
            $actuel = StudioMembre::where('student_id', $s->id)->whereHas('groupe', fn ($q) => $q->where('formation_id', $g->formation_id)->where('status', '!=', 'evalue'))->with('groupe')->lockForUpdate()->first();
            if ($actuel) {
                $this->verifierOuvert($actuel->groupe);
                if ($actuel->studio_groupe_id === $g->id) {
                    return null;
                }
                $actuel->delete();
            }

            return $g->membres()->create(['student_id' => $s->id]);
        });
        if ($m) {
            $this->annoncerGroupe($m->load('student.user'), $g);
            AuditLog::record('Studio Creative : étudiant placé', $s->matricule.' — '.$g->nom);
        }
    }

    public function retirer(StudioMembre $m): void
    {
        $this->verifierOuvert($m->groupe);
        AuditLog::record('Studio Creative : étudiant retiré', $m->student->matricule.' — '.$m->groupe->nom);
        $m->delete();
    }

    private function verifierOuvert(StudioGroupe $g): void
    {
        if (in_array($g->status, ['jury', 'evalue'], true)) {
            throw ValidationException::withMessages(['groupe' => 'Le projet de « '.$g->nom.' » est au jury ou déjà évalué : le groupe ne change plus.']);
        }
    }

    private function annoncerGroupe(StudioMembre $m, StudioGroupe $g): void
    {
        $m->student->user->notify(new Avis('Studio Creative : votre groupe', 'Vous êtes dans « '.$g->nom.' »'.($g->projet ? ' pour le projet « '.$g->projet.' »' : '').'.'.($g->due_on ? ' Dépôt attendu le '.$g->due_on->translatedFormat('j F Y').'.' : ''),
            route('etudiant.excellence'), 'fa-people-group', 'info', true));
    }

    public function deposer(StudioGroupe $g, Student $s, ?string $path, ?string $nom, ?string $lien, ?string $message, ?string $part): void
    {
        abort_unless($g->membres->contains('student_id', $s->id) && in_array($g->status, StudioGroupe::DEPOT, true), 403);
        $g->update(array_filter(['path' => $path, 'original_name' => $nom], fn ($v) => $v !== null) + ['lien' => $lien, 'message' => $message, 'status' => 'depose', 'depose_at' => now(), 'retour' => null]);
        $g->membres->firstWhere('student_id', $s->id)->update(['part' => $part]);
        $this->prevenirEquipe($g->formation_id, 'Studio Creative : projet déposé', $g->nom.' ('.$g->formation->code.') a déposé son projet. Contrôlez-le, puis envoyez-le au jury.', 'fa-box-open', 'info');
    }

    /** Contrôle avant le jury : envoi (72 h pour évaluer) ou retour au groupe. */
    public function controler(StudioGroupe $g, bool $conforme, ?string $retour): void
    {
        abort_unless($g->status === 'depose', 422);
        if (! $conforme) {
            $g->update(['status' => 'a_corriger', 'retour' => $retour]);
            $this->prevenirGroupe($g, 'Studio Creative : projet à corriger', 'Le projet de « '.$g->nom.' » doit être corrigé avant le jury : '.$retour, 'warn');

            return;
        }
        $g->update(['status' => 'jury', 'jury_at' => now(), 'jury_due_at' => now()->addHours(Excellence::DELAI_JURY_H), 'jury_rappel_at' => null, 'retour' => null]);
        $this->prevenirEquipe($g->formation_id, 'Studio Creative : projet au jury', $g->nom.' ('.$g->formation->code.') attend l’évaluation du jury avant le '.$g->jury_due_at->translatedFormat('j F à H\hi').'.', 'fa-scale-balanced', 'warn', true);
        $this->prevenirGroupe($g, 'Studio Creative : votre projet part au jury', 'Le projet de « '.$g->nom.' » est conforme. Il part au jury, qui l’évalue à huis clos sous 72 heures. Suivez chaque étape dans votre espace.', 'info');
    }

    public function evaluer(StudioGroupe $g, array $notes, array $perso, array $controles, ?string $avis): void
    {
        abort_unless($g->status === 'jury', 422);
        DB::transaction(function () use ($g, $notes, $perso, $controles, $avis) {
            foreach ($g->membres as $m) {
                $m->update(['note_perso' => (int) $perso[$m->id]]);
            }
            $g->update(['notes' => array_map('intval', $notes), 'controles' => array_map('boolval', $controles), 'avis' => $avis, 'status' => 'evalue', 'evalue_at' => now(), 'evalue_par' => auth()->id()]);
        });
        AuditLog::record('Studio Creative : évaluation du jury', $g->nom.' ('.$g->formation->code.') — '.$g->noteProjet().'/100');
        foreach ($g->load('membres.student.user')->membres as $m) {
            $m->setRelation('groupe', $g);
            $m->student->user->notify(new Avis('Studio Creative : résultat du jury', 'Votre note : '.$this->n($m->note()).'/100. '.($m->valide() ? 'Studio Creative validé.' : 'Studio Creative non validé : il faut 70/100, dont au moins 60/100 sur votre part personnelle. L’équipe vous proposera un rattrapage.'),
                route('etudiant.excellence'), 'fa-scale-balanced', $m->valide() ? 'ok' : 'warn', true));
        }
    }

    private function prevenirGroupe(StudioGroupe $g, string $titre, string $texte, string $ton): void
    {
        $g->load('membres.student.user')->membres->each(fn ($m) => $m->student->user->notify(new Avis($titre, $texte, route('etudiant.excellence'), 'fa-people-group', $ton, true)));
    }

    /* ---------- Studio Intensif ---------- */

    /** Étudiants sans passage à venir et sans Studio Intensif validé. */
    public function aConvoquer(int $formationId, int $promotionId): Collection
    {
        $pris = StudioIntensif::where('formation_id', $formationId)->get()->filter(fn ($p) => in_array($p->status, StudioIntensif::OUVERTS, true) || $p->note() >= Excellence::SEUIL)->pluck('student_id');

        return $this->inscrits($formationId, $promotionId)->whereNotIn('id', $pris)->values();
    }

    /**
     * Programme les passages : ordre tiré au sort, un étudiant par créneau, tous les jours, week-ends compris.
     *
     * @param  array<string>  $heures  créneaux de début (« 09:00 »)
     * @param  array<string>  $briefs  un brief est tiré au sort pour chaque étudiant
     */
    public function programmer(Formation $f, Collection $etudiants, Carbon $premier, array $heures, array $briefs, ?string $lieu): Collection
    {
        $this->verifierPreavis($premier->copy()->startOfDay());
        if ($etudiants->isEmpty()) {
            throw ValidationException::withMessages(['programmation' => 'Aucun étudiant à convoquer dans cette session.']);
        }
        sort($heures);
        $minutes = array_map(fn ($h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2), $heures);
        foreach (array_slice($minutes, 1) as $i => $m) {
            if ($m - $minutes[$i] < array_sum(Excellence::DEROULE)) {
                throw ValidationException::withMessages(['heures' => 'Laissez au moins 2 h 30 entre deux créneaux.']);
            }
        }
        $jour = $premier->copy()->startOfDay();
        $passages = DB::transaction(function () use ($etudiants, $f, $heures, $briefs, $lieu, $jour) {
            $out = collect();
            foreach ($etudiants->shuffle()->values()->chunk(count($heures)) as $lot) {
                foreach ($lot->values() as $i => $s) {
                    $out->push(StudioIntensif::create(['student_id' => $s->id, 'formation_id' => $f->id, 'starts_at' => $jour->copy()->setTimeFromTimeString($heures[$i]), 'ordre' => $out->count() + 1,
                        'brief' => $briefs ? $briefs[array_rand($briefs)] : null, 'lieu' => $lieu]));
                }
                $jour->addDay();
            }
            AuditLog::record('Studio Intensif programmé', $f->code.' — '.$out->count().' passage(s)');

            return $out;
        });
        $passages->each(fn ($p) => $this->convoquer($p->load('student.user', 'formation')));

        return $passages;
    }

    private function verifierPreavis(Carbon $jour): void
    {
        if ($jour->copy()->startOfDay()->lt(today()->addDays(Excellence::PREAVIS_J))) {
            throw ValidationException::withMessages(['premier' => 'Le préavis est de 7 jours : choisissez une date à partir du '.today()->addDays(Excellence::PREAVIS_J)->translatedFormat('j F Y').'.']);
        }
    }

    private function convoquer(StudioIntensif $p, bool $report = false): void
    {
        $quand = $p->starts_at->translatedFormat('l j F Y à H\hi');
        $p->student->user->notify(new Avis($report ? 'Studio Intensif : nouvelle date' : 'Studio Intensif : votre convocation', 'Votre passage est fixé au '.$quand.' (2 h 30).'.($p->lieu ? ' Lieu ou lien : '.$p->lieu.'.' : '').' Le brief vous sera remis le jour même.',
            route('etudiant.excellence'), 'fa-stopwatch', 'warn', true));
    }

    public function demanderReport(StudioIntensif $p, string $motif): void
    {
        abort_unless($p->peutDemanderReport(), 422);
        $p->update(['status' => 'report_demande', 'report_motif' => $motif, 'report_demande_at' => now()]);
        $this->prevenirEquipe($p->formation_id, 'Studio Intensif : report demandé', $p->student->user->name.' demande un report : '.$motif, 'fa-calendar-xmark', 'warn', true);
    }

    /** Nouvelle date. Le report de l'étudiant ne sert qu'une fois ; une panne ou un choix de l'école n'est pas décompté. */
    public function reporter(StudioIntensif $p, Carbon $quand, bool $decompte): void
    {
        abort_unless($p->status !== 'evalue', 422);
        $this->verifierPreavis($quand);
        $p->update(['starts_at' => $quand, 'status' => 'convoque', 'report_utilise' => $p->report_utilise || $decompte, 'rappel_at' => null]);
        $this->convoquer($p->load('student.user'), true);
        AuditLog::record('Studio Intensif reporté', $p->student->matricule.' — '.$quand->format('d/m/Y H:i').($decompte ? ' (report de l’étudiant)' : ' (sans décompte)'));
    }

    public function refuserReport(StudioIntensif $p): void
    {
        abort_unless($p->status === 'report_demande', 422);
        $p->update(['status' => 'convoque']);
        $p->student->user->notify(new Avis('Studio Intensif : report refusé', 'Votre passage est maintenu au '.$p->starts_at->translatedFormat('l j F Y à H\hi').'.', route('etudiant.excellence'), 'fa-stopwatch', 'warn', true));
    }

    public function noterIntensif(StudioIntensif $p, array $notes, ?string $avis, ?string $retour): void
    {
        abort_unless($p->status !== 'evalue' && $p->starts_at->isPast(), 422);
        $p->update(['notes' => array_map('intval', $notes), 'avis' => $avis, 'retour' => $retour, 'status' => 'evalue', 'evalue_at' => now(), 'evalue_par' => auth()->id()]);
        AuditLog::record('Studio Intensif évalué', $p->student->matricule.' — '.$p->note().'/100');
        $ok = $p->note() >= Excellence::SEUIL;
        $p->student->user->notify(new Avis('Studio Intensif : votre résultat', 'Votre note : '.$p->note().'/100. '.($ok ? 'Studio Intensif validé.' : 'Il faut 70/100. L’équipe vous proposera un rattrapage.'), route('etudiant.excellence'), 'fa-stopwatch', $ok ? 'ok' : 'warn', true));
    }

    /* ---------- Suivi et certification ---------- */

    /** La formation de cet étudiant relève-t-elle du programme (session activée) ? */
    public static function concerne(Student $s, Formation $f): bool
    {
        $e = $s->enrollments->firstWhere('formation_id', $f->id);

        return (bool) ($e?->promotion ?? $s->promotion)?->excellence;
    }

    /**
     * Bilan complet : conditions, notes, score provisoire et couleur, toujours recalculés.
     *
     * @return array{conditions: array, notes: array, score: ?float, mention: ?string, couleur: string, alertes: array, dossier: ?ExcellenceDossier, pret: bool}
     */
    public function bilan(Student $s, Formation $f): array
    {
        $dossier = ExcellenceDossier::where(['student_id' => $s->id, 'formation_id' => $f->id])->first();
        $lignes = $s->scheduleRows()->where('formation_id', $f->id);
        $projets = $s->assignments()->whereHas('project', fn ($q) => $q->where('formation_id', $f->id))->get();
        $quiz = Quiz::where('formation_id', $f->id)->where('published', true)->with(['attempts' => fn ($q) => $q->where('student_id', $s->id)->whereNotNull('submitted_at')])->get();
        $quizOk = $quiz->where('required', true)->every(fn ($q) => $q->attempts->max('percent') !== null && $q->attempts->max('percent') >= $q->pass_percent);
        $assiduite = $s->attendanceRate($f->id);
        $membre = StudioMembre::with('groupe')->where('student_id', $s->id)->whereHas('groupe', fn ($q) => $q->where('formation_id', $f->id))->get()->sortByDesc(fn ($m) => [$m->valide(), $m->id])->first();
        $reco = $s->recoProjects()->with('reviews')->where('formation_id', $f->id)->where('status', 'evalue')->latest('id')->first();
        $noteReco = ($r = $reco?->bilan('final')) ? round($r->score * 5, 1) : null;
        $stage = $s->conventions()->where('formation_id', $f->id)->first();
        $dispense = $stage?->status === 'dispense';
        $noteStage = $stage?->status === 'terminee' ? $stage->note() : null;
        $intensif = StudioIntensif::where(['student_id' => $s->id, 'formation_id' => $f->id])->get()->sortByDesc(fn ($p) => [$p->note() ?? -1, $p->id])->first();
        $pro = Excellence::total($dossier?->professionnalisme, Excellence::PROFESSIONNALISME);
        $port = Excellence::total($dossier?->portfolio, Excellence::PORTFOLIO);
        $studioOk = (bool) $membre?->valide();

        $notes = [
            'intensif' => $intensif?->note(), 'tp' => $dossier?->note_tp ?? $this->propositionTp($projets, $quiz),
            'studio' => $studioOk ? $membre->note() : ($noteReco ?? $membre?->note()), 'immersion' => $noteStage, 'professionnalisme' => $pro, 'portfolio' => $port,
        ];
        $conditions = [
            ['Frais soldés', $lignes->isNotEmpty() && $lignes->every(fn ($x) => $x->remaining() === 0), $lignes->sum(fn ($x) => $x->remaining()) ? fcfa($lignes->sum(fn ($x) => $x->remaining())).' restants' : null],
            ['TP et évaluations', $projets->isNotEmpty() && $projets->every(fn ($a) => $a->status === 'valide') && $quizOk, $projets->where('status', 'valide')->count().' / '.$projets->count().' projets validés'],
            ['Assiduité', $assiduite !== null && $assiduite >= Student::MIN_ATTENDANCE, $assiduite !== null ? $assiduite.' %, minimum '.Student::MIN_ATTENDANCE.' %' : 'Pas encore de relevé'],
            ['Studio Creative ou RECO 60', $studioOk || $reco, match (true) { $studioOk => $this->n($membre->note()).'/100', (bool) $reco => 'RECO 60 évalué', (bool) $membre => $membre->groupe->nom.' : '.mb_strtolower(StudioGroupe::STATUSES[$membre->groupe->status][0]), default => 'Pas encore de groupe' }],
            ['Immersion d’un mois', $dispense || ($noteStage !== null && $noteStage >= Excellence::SEUIL), $dispense ? 'Dispensé' : ($noteStage !== null ? $noteStage.'/100' : Convention::label($stage)[0])],
            ['Studio Intensif', ($notes['intensif'] ?? 0) >= Excellence::SEUIL, match (true) { $notes['intensif'] !== null => $notes['intensif'].'/100', $intensif?->status === 'convoque' => 'Passage le '.$intensif->starts_at->translatedFormat('j F à H\hi'), (bool) $intensif => StudioIntensif::STATUSES[$intensif->status][0], default => 'À programmer' }],
            ['Portfolio', ($port ?? 0) >= Excellence::SEUIL, $port !== null ? $port.'/100' : 'Pas encore noté'],
            ['Décision du conseil', $dossier?->decision === 'certifie', $dossier?->decision ? Excellence::DECISIONS[$dossier->decision][0] : 'En attente'],
        ];

        $manque = collect($notes)->filter(fn ($v, $k) => $v === null && ! ($k === 'immersion' && $dispense));
        $poids = collect(Excellence::POIDS)->reject(fn ($p, $k) => $k === 'immersion' && $dispense);   // dispense : les autres notes gardent leurs proportions
        $score = $manque->isEmpty() ? round($poids->map(fn ($p, $k) => $notes[$k] * $p[1])->sum() / $poids->sum(fn ($p) => $p[1]), 1) : null;
        $sept = collect($conditions)->take(7)->every(fn ($c) => $c[1]);

        $rouge = array_values(array_filter([
            $assiduite !== null && $assiduite < Student::MIN_ATTENDANCE ? 'Assiduité à '.$assiduite.' %' : null,
            $membre && $membre->note() !== null && ! $studioOk && ! $reco ? 'Studio Creative non validé' : null,
            $noteStage !== null && $noteStage < Excellence::SEUIL ? 'Immersion sous 70/100' : null,
            $notes['intensif'] !== null && $notes['intensif'] < Excellence::SEUIL ? 'Studio Intensif sous 70/100' : ($intensif?->status === 'absent' ? 'Absent au Studio Intensif' : null),
            $pro !== null && $pro < Excellence::SEUIL ? 'Professionnalisme sous 70/100' : null,
            $port !== null && $port < Excellence::SEUIL ? 'Portfolio sous 70/100' : null,
        ]));
        $orange = array_values(array_filter([
            $lignes->contains(fn ($x) => $x->remaining() > 0 && $x->due_on->copy()->endOfDay()->isPast()) ? 'Paiement en retard' : null,
            ($n = $projets->filter->isLate()->count()) ? $n.' projet(s) en retard' : null,
            $membre?->groupe->enRetard() ? 'Projet Studio Creative en retard' : null,
            ! $sept && ($fin = $s->accessEndsOn()) && $fin->lte(today()->addDays(30)) ? 'Fin de formation le '.$fin->translatedFormat('j F').' : conditions à terminer' : null,
        ]));

        return ['conditions' => $conditions, 'notes' => $notes, 'score' => $score, 'mention' => $score !== null ? Excellence::mention($score) : null, 'couleur' => $rouge ? 'rouge' : ($orange ? 'orange' : 'vert'),
            'alertes' => [...$rouge, ...$orange], 'dossier' => $dossier, 'pret' => $sept && $score !== null && $score >= Excellence::SEUIL && $pro >= Excellence::SEUIL];
    }

    /** Note proposée pour les TP : part des projets validés, moyennée avec le meilleur résultat à chaque quiz. */
    private function propositionTp(Collection $projets, Collection $quiz): ?int
    {
        $parts = array_filter([$projets->isNotEmpty() ? $projets->where('status', 'valide')->count() / $projets->count() * 100 : null,
            ($q = $quiz->map(fn ($x) => $x->attempts->max('percent'))->filter(fn ($v) => $v !== null))->isNotEmpty() ? $q->avg() : null], fn ($v) => $v !== null);

        return $parts ? (int) round(array_sum($parts) / count($parts)) : null;
    }

    /** Points d'assiduité et de délais proposés d'après les relevés ; le formateur garde la main. */
    public function propositionProfessionnalisme(Student $s, Formation $f): array
    {
        $taux = $s->attendanceRate($f->id);
        $rendus = $s->assignments()->whereHas('project', fn ($q) => $q->where('formation_id', $f->id))->whereNotNull('submitted_at')->get();

        return array_filter(['assiduite' => $taux !== null ? (int) round($taux / 4) : null,
            'delais' => $rendus->isNotEmpty() ? (int) round($rendus->filter(fn ($a) => $a->submitted_at->lte($a->due_on->copy()->endOfDay()))->count() / $rendus->count() * 25) : null], fn ($v) => $v !== null);
    }

    public function noterDossier(Student $s, Formation $f, array $valeurs): ExcellenceDossier
    {
        $d = ExcellenceDossier::updateOrCreate(['student_id' => $s->id, 'formation_id' => $f->id], $valeurs);
        AuditLog::record('EVC Excellence : dossier noté', $s->matricule.' — '.$f->code);

        return $d;
    }

    /** Décision du conseil : « certifié » exige toutes les conditions ; les autres décisions exigent un motif. */
    public function decider(Student $s, Formation $f, string $decision, ?string $motif): void
    {
        abort_unless(auth()->user()?->can('admin.certificats') && isset(Excellence::DECISIONS[$decision]) && self::concerne($s, $f), 403);
        $b = $this->bilan($s, $f);
        if ($decision === 'certifie' && ! $b['pret']) {
            throw ValidationException::withMessages(['decision' => 'Une condition manque : les sept premières conditions, le professionnalisme à 70 et un score d’au moins 70/100 sont obligatoires.']);
        }
        if ($decision !== 'certifie' && ! $motif) {
            throw ValidationException::withMessages(['motif' => 'Expliquez la décision à l’étudiant.']);
        }
        $ok = $decision === 'certifie';
        ExcellenceDossier::updateOrCreate(['student_id' => $s->id, 'formation_id' => $f->id], ['decision' => $decision, 'motif' => $motif, 'score' => $b['score'], 'mention' => $ok ? $b['mention'] : null, 'decide_par' => auth()->id(), 'decide_at' => now()]);
        AuditLog::record('EVC Excellence : décision du conseil', $s->matricule.' — '.$f->code.' — '.Excellence::DECISIONS[$decision][0]);
        $s->user->notify(new Avis('Décision du conseil de certification', $f->name.' : '.Excellence::DECISIONS[$decision][0].($ok ? '. '.$b['mention'].', '.$this->n($b['score']).'/100. Votre dossier part maintenant au registre.' : '. '.$motif.' Vous avez 5 jours ouvrés pour demander un réexamen par la messagerie.'),
            route('etudiant.excellence'), 'fa-award', $ok ? 'ok' : 'warn', true));
    }

    /* ---------- Tâche automatique ---------- */

    /** Rappels du jury et du Studio Intensif, puis alertes des étudiants dont la situation s'est dégradée. */
    public function quotidien(): array
    {
        $n = ['jury' => 0, 'intensif' => 0, 'alertes' => 0, 'jures' => app(JuryService::class)->rappels()];
        foreach (StudioGroupe::with('formation')->where('status', 'jury')->whereNull('jury_rappel_at')->where('jury_due_at', '<=', now()->addDay())->get() as $g) {
            $retard = $g->jury_due_at->isPast();
            $this->prevenirEquipe($g->formation_id, $retard ? 'Jury en retard' : 'Jury : dernier jour', $g->nom.' ('.$g->formation->code.') : évaluation '.($retard ? 'attendue depuis le ' : 'à rendre avant le ').$g->jury_due_at->translatedFormat('j F à H\hi').'.', 'fa-scale-balanced', $retard ? 'bad' : 'warn', true);
            $g->update(['jury_rappel_at' => now()]);
            $n['jury']++;
        }
        foreach (StudioIntensif::with('student.user')->where('status', 'convoque')->whereNull('rappel_at')->whereBetween('starts_at', [now(), now()->addDays(2)])->get() as $p) {
            $p->student->user->notify(new Avis('Studio Intensif : c’est bientôt', 'Votre passage est le '.$p->starts_at->translatedFormat('l j F à H\hi').'. Préparez vos outils et votre connexion.'.($p->lieu ? ' Lieu ou lien : '.$p->lieu.'.' : ''), route('etudiant.excellence'), 'fa-stopwatch', 'warn', true));
            $p->update(['rappel_at' => now()]);
            $n['intensif']++;
        }
        $rang = ['vert' => 0, 'orange' => 1, 'rouge' => 2];
        foreach (Enrollment::with('formation', 'student.user', 'student.enrollments.promotion', 'student.promotion', 'student.formations')->where('status', 'en_cours')->whereHas('student', fn ($q) => $q->debiteurs()->where('status', 'actif'))->get() as $e) {
            if (! self::concerne($e->student, $e->formation)) {
                continue;
            }
            $b = $this->bilan($e->student, $e->formation);
            $avant = $b['dossier']?->couleur ?? 'vert';
            if ($b['couleur'] === $avant) {
                continue;
            }
            ExcellenceDossier::updateOrCreate(['student_id' => $e->student_id, 'formation_id' => $e->formation_id], ['couleur' => $b['couleur']]);
            if ($rang[$b['couleur']] > $rang[$avant]) {
                $rouge = $b['couleur'] === 'rouge';
                $texte = implode('. ', $b['alertes']).'. Ce n’est pas une sanction : '.($rouge ? 'l’équipe va vous proposer un entretien et un plan d’action.' : 'corrigez ce point pour revenir au vert.');
                $e->student->user->notify(new Avis($rouge ? 'Votre certification est compromise' : 'Point de vigilance', $texte, route('etudiant.excellence'), 'fa-traffic-light', $rouge ? 'bad' : 'warn', true));
                if ($rouge) {
                    $this->prevenirEquipe($e->formation_id, 'Étudiant en alerte rouge', $e->student->user->name.' ('.$e->formation->code.') : '.implode(', ', $b['alertes']).'. Entretien à prévoir.', 'fa-traffic-light', 'bad');
                }
                $n['alertes']++;
            }
        }

        return $n;
    }

    public function prevenirEquipe(int $formationId, string $titre, string $texte, string $icone, string $ton, bool $mail = false): void
    {
        $vue = str_contains($titre, 'Intensif') ? 'intensif' : (str_contains($titre, 'alerte') ? 'suivi' : 'studio');
        $this->equipe($formationId)->each(fn (User $u) => $u->notify(new Avis($titre, $texte, route(($u->space() === 'formateur' ? 'formateur' : 'admin').'.excellence', ['vue' => $vue]), $icone, $ton, $mail)));
    }

    /** Formateurs de la formation et administrateurs des projets. */
    private function equipe(int $formationId): Collection
    {
        return User::permission('admin.projets')->get()->merge(User::whereHas('trainerProfiles', fn ($q) => $q->where('formation_id', $formationId))->get())->unique('id')->where('status', '!=', 'suspendu');
    }

    private function n(?float $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1, ',', ''), '0'), ',');
    }
}
