<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Student extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['actif' => 'Actif', 'suspendu' => 'Suspendu', 'certifie' => 'Certifié', 'abandon' => 'Abandon'];

    /** Seuil d'assiduité exigé pour la certification. */
    public const MIN_ATTENDANCE = 80;

    /** Suspension ou abandon : la dette est gelée. Retour : elle reprend, échéances décalées de la durée de l'absence. */
    protected static function booted(): void
    {
        static::updating(function (Student $s) {
            if (! $s->isDirty('status')) {
                return;
            }
            $gele = in_array($s->status, ['suspendu', 'abandon'], true);
            if ($gele) {
                $s->debt_frozen_at ??= now()->toDateString();
            } elseif ($s->debt_frozen_at) {
                $jours = (int) $s->debt_frozen_at->startOfDay()->diffInDays(now()->startOfDay());
                foreach ($jours > 0 ? $s->schedules()->whereNull('penalty_for_id')->whereDate('due_on', '>=', $s->debt_frozen_at->toDateString())->get() : [] as $e) {
                    $e->update(['due_on' => $e->due_on->addDays($jours)->toDateString()]);
                }
                $s->debt_frozen_at = null;
                $s->refreshAllocation();
            }
        });
    }

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'access_until' => 'date', 'debt_frozen_at' => 'date', 'reseaux' => 'array', 'urgence' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function formations(): BelongsToMany
    {
        return $this->belongsToMany(Formation::class, 'enrollments')->withPivot(['mode', 'status', 'promotion_id', 'ended_on', 'certificat_ecarte_at', 'certificat_ecarte_motif', 'assiduite_validee_at'])->orderBy('position');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class);
    }

    public function candidatures(): HasMany
    {
        return $this->hasMany(Candidature::class);
    }

    /** URL de la photo de profil : avatar du compte, sinon photo jointe à la candidature. */
    public function photoUrl(): ?string
    {
        if ($url = $this->user?->avatarUrl()) {
            return $url;
        }

        return $this->photoCandidature() ? route('fichier.photo', $this) : null;
    }

    /** Personne à prévenir : celle du profil, sinon celle donnée à la préinscription. @return array{nom: string, lien: string, tel: string, ville: string} */
    public function contactUrgence(): array
    {
        $vide = ['nom' => '', 'lien' => '', 'tel' => '', 'ville' => ''];
        if (array_filter($this->urgence ?? [])) {
            return array_merge($vide, $this->urgence);
        }
        $r = $this->reponsesPreinscription();
        $v = fn (string $k) => trim((string) ($r['Contact - '.$k][0] ?? ''));

        return ['nom' => trim($v('Prénoms').' '.$v('Nom')), 'lien' => $v('Lien'), 'tel' => $v('WhatsApp') ?: $v('Téléphone'), 'ville' => $v('Ville')];
    }

    /** Liens vers les réseaux : ceux du profil (même vidés par l'étudiant), sinon ceux donnés à la préinscription. @return array<string, string> */
    public function liensReseaux(): array
    {
        if ($this->reseaux !== null) {
            return array_filter($this->reseaux);
        }
        $liens = [];
        foreach (\App\Support\Liens::analyser((string) ($this->reponsesPreinscription()['Liens pages et profils'][0] ?? ''))[0] as $lien) {
            $liens[\App\Support\Liens::reseau($lien) ?? 'site'] ??= $lien;
        }

        return $liens;
    }

    private function reponsesPreinscription(): array
    {
        return array_map(fn ($v) => array_values((array) $v), (array) ($this->candidatures->sortByDesc('id')->first()?->answers ?? []));
    }

    public const DISPONIBILITES = ['En journée', 'Le soir', 'Le week-end', 'À tout moment'];

    /** Avancement du profil : [rubrique => [onglet, rempli ?]]. */
    public function profilComplet(): array
    {
        $u = $this->contactUrgence();

        return [
            'Photo' => ['identite', (bool) $this->user->avatarUrl()],
            'Date de naissance' => ['identite', (bool) $this->birth_date],
            'Genre' => ['identite', (bool) $this->gender],
            'Nationalité' => ['identite', (bool) $this->nationality],
            'Téléphone' => ['coordonnees', (bool) $this->user->phone],
            'Pays et ville' => ['coordonnees', $this->country && $this->city],
            'Quartier' => ['coordonnees', (bool) $this->district],
            'Situation actuelle' => ['coordonnees', (bool) $this->occupation],
            'Niveau d’études' => ['coordonnees', (bool) $this->education_level],
            'Disponibilité' => ['coordonnees', (bool) $this->disponibilite],
            'Un réseau social' => ['reseaux', (bool) $this->liensReseaux()],
            'Logiciels maîtrisés' => ['reseaux', (bool) $this->logiciels],
            'Contact d’urgence' => ['urgence', $u['nom'] !== '' && $u['tel'] !== ''],
        ];
    }

    private array $eligibiliteCache = [];

    /** Première photo d'identité jointe à une candidature, présente sur le disque. */
    public function photoCandidature(): ?\App\Models\CandidatureFile
    {
        if (! isset($this->photoCandidatureCache)) {
            $this->photoCandidatureCache = CandidatureFile::whereHas('candidature', fn ($q) => $q->where('student_id', $this->id))
                ->oldest()->get()
                ->first(fn ($f) => preg_match('/\.(jpe?g|png|webp|gif)$/i', $f->original_name ?? '')
                    && \Illuminate\Support\Facades\Storage::disk('local')->exists($f->path));
        }

        return $this->photoCandidatureCache;
    }

    private ?\App\Models\CandidatureFile $photoCandidatureCache = null;

    /* ---------- Fin de formation : compte en lecture seule ---------- */
    private ?\Illuminate\Support\Carbon $accessEndCache = null;

    private bool $accessEndComputed = false;

    /** Fin de l'accès complet : date de prolongation fixée par l'administration, sinon la fin la plus tardive parmi les formations de l'étudiant. */
    public function accessEndsOn(): ?\Illuminate\Support\Carbon
    {
        if (! $this->accessEndComputed) {
            $this->accessEndComputed = true;
            $ens = $this->enrollments()->with('promotion:id,ends_on')->get();
            if ($ens->isEmpty()) {
                $end = $this->promotion_id ? Promotion::whereKey($this->promotion_id)->value('ends_on') : null;
            } else {
                $ends = $ens->map(fn ($e) => $e->ended_on
                    ?? ($e->status === 'en_cours'
                        ? ($e->promotion_id ? $e->promotion?->ends_on : ($this->promotion_id ? Promotion::whereKey($this->promotion_id)->value('ends_on') : null))
                        : $e->updated_at->toDateString()));
                $end = $ends->contains(null) ? null : $ends->max();
            }
            $this->accessEndCache = $this->access_until?->copy() ?? ($end ? \Illuminate\Support\Carbon::parse($end) : null);
        }

        return $this->accessEndCache?->copy();
    }

    /** Formation terminée : connexion possible, consultation seule, messagerie uniquement. */
    public function isReadOnly(): bool
    {
        if (($end = $this->accessEndsOn()) !== null && $end->endOfDay()->isPast()) {
            return true;
        }
        $ens = $this->enrollments()->select('status')->get();

        return $ens->isNotEmpty() && $ens->every(fn ($e) => $e->status !== 'en_cours');
    }

    /**
     * SQL : fin d'accès calculée par formation (comme accessEndsOn) — fin manuelle (ended_on) ou
     * fin de la session de chaque inscription ; NULL si au moins une formation n'a pas de fin.
     */
    private const PROMO_END_SQL = "(SELECT CASE
        WHEN COUNT(e.id) = 0 THEN (SELECT sp.ends_on FROM promotions sp WHERE sp.id = students.promotion_id)
        WHEN SUM(COALESCE(e.ended_on, CASE WHEN e.status = 'en_cours' THEN p.ends_on ELSE DATE(e.updated_at) END) IS NULL) > 0 THEN NULL
        ELSE MAX(COALESCE(e.ended_on, CASE WHEN e.status = 'en_cours' THEN p.ends_on ELSE DATE(e.updated_at) END))
        END FROM enrollments e
        LEFT JOIN promotions p ON p.id = COALESCE(e.promotion_id, students.promotion_id)
        WHERE e.student_id = students.id)";

    /** Étudiants dont la formation est terminée (access_until ou dernière session passée) — isReadOnly en SQL. */
    public function scopeFormationTerminee(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        $today = now()->toDateString();

        return $q->where(function ($w) use ($today) {
            $w->where(fn ($x) => $x->whereNotNull('access_until')->whereDate('access_until', '<', $today))
                ->orWhere(fn ($x) => $x->whereNull('access_until')->whereRaw(self::PROMO_END_SQL.' < ?', [$today]))
                ->orWhere(fn ($x) => $x->whereHas('enrollments')
                    ->whereDoesntHave('enrollments', fn ($e) => $e->where('status', 'en_cours')));
        });
    }

    /** Étudiants encore en formation : pas de fin d'accès passée (ou prolongée à une date future). */
    public function scopeFormationEnCours(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        $today = now()->toDateString();

        return $q->where(fn ($w) => $w->whereNull('access_until')->orWhereDate('access_until', '>=', $today))
            ->where(fn ($w) => $w->whereNotNull('access_until')
                ->orWhereRaw(self::PROMO_END_SQL.' IS NULL')
                ->orWhereRaw(self::PROMO_END_SQL.' >= ?', [$today]))
            ->where(fn ($w) => $w->whereDoesntHave('enrollments')
                ->orWhereHas('enrollments', fn ($e) => $e->where('status', 'en_cours')));
    }

    /** Étudiants réellement actifs : statut actif + formation en cours + compte créé et activé. */
    public function scopeActifs(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        return $q->where('status', 'actif')->formationEnCours()
            ->whereHas('user', fn ($u) => $u->whereNotNull('email_verified_at'));
    }

    public function finalReports(): HasMany
    {
        return $this->hasMany(FinalReport::class);
    }

    /** E-conventions de stage (une par formation). */
    public function conventions(): HasMany
    {
        return $this->hasMany(Convention::class);
    }

    /** Stage exigé de tous les étudiants, sauf sessions terminées avant la date fixée dans Paramètres (« stage_depuis », vide par défaut). */
    public function stageRequis(Formation $f): bool
    {
        if (! $depuis = Setting::get('stage_depuis')) {
            return true;
        }
        $e = $this->enrollments->firstWhere('formation_id', $f->id);
        $end = ($e?->promotion ?? $this->promotion)?->ends_on;

        return ! $end || $end->toDateString() >= $depuis || $this->conventions->contains('formation_id', $f->id);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(PaymentSchedule::class)->orderBy('due_on');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('paid_on');
    }

    public function presences(): HasMany
    {
        return $this->hasMany(Presence::class);
    }

    /** Livres payants : achats déclarés ou confirmés. */
    public function purchases(): HasMany
    {
        return $this->hasMany(ResourcePurchase::class);
    }

    public function aAchete(int $resourceId): bool
    {
        return $this->purchases()->where('resource_id', $resourceId)->where('support', 'numerique')->where('status', 'valide')->exists();
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(ResourceDownload::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function jobApplications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function recoProjects(): HasMany
    {
        return $this->hasMany(RecoProject::class);
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }

    public function videoProgress(): HasMany
    {
        return $this->hasMany(VideoProgress::class);
    }

    public function getNameAttribute(): string
    {
        return $this->user->name;
    }

    public function firstName(): string
    {
        return explode(' ', $this->user->name)[0];
    }

    public static function nextMatricule(): string
    {
        $prefix = 'EVC-'.now()->format('y').'-';
        $last = static::where('matricule', 'like', $prefix.'%')->orderByDesc('matricule')->value('matricule');

        return $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }

    /* ---------- Paiements ---------- */
    /** Étudiants dont la dette compte : ni suspendu (fiche ou compte), ni abandon. Leurs versements, eux, restent toujours en caisse. */
    public function scopeDebiteurs($query): void
    {
        $query->whereNotIn('students.status', ['suspendu', 'abandon'])->whereDoesntHave('user', fn ($u) => $u->where('status', 'suspendu'));
    }

    /** Dette gelée : rien n'est dû tant que l'étudiant ne revient pas ; le montant est gardé pour mémoire. */
    public function detteGelee(): bool
    {
        return in_array($this->status, ['suspendu', 'abandon'], true) || $this->user?->status === 'suspendu';
    }

    public function discounts()
    {
        return $this->hasMany(Discount::class);
    }

    public function totalDue(): int
    {
        return (int) $this->schedules->sum('amount');
    }

    /** Part des pénalités de retard dans le total dû. */
    public function penalties(): int
    {
        return (int) $this->schedules->whereNotNull('penalty_for_id')->sum('amount');
    }

    public function totalPaid(): int
    {
        return (int) $this->payments->sum('amount');
    }

    public function balance(): int
    {
        return max(0, $this->totalDue() - $this->totalPaid());
    }

    private ?array $allocationCache = null;

    /** Répartition des versements sur les échéances, de la plus ancienne à la plus récente : [schedule_id => montant]. */
    public function allocation(): array
    {
        if ($this->allocationCache !== null) {
            return $this->allocationCache;
        }
        $lines = $this->schedules->sortBy([['due_on', 'asc'], ['id', 'asc']])->values();
        $out = $lines->mapWithKeys(fn ($s) => [$s->id => 0])->all();
        $rest = $lines->mapWithKeys(fn ($s) => [$s->id => $s->amount])->all();
        foreach ($this->payments->sortBy([['paid_on', 'asc'], ['id', 'asc']]) as $p) {
            $amt = $p->amount;
            $order = $lines;
            if ($p->payment_schedule_id && ($rest[$p->payment_schedule_id] ?? 0) > 0) {
                // L'échéance visée, puis sa pénalité de retard, puis les autres.
                $rang = fn ($s) => $s->id === $p->payment_schedule_id ? 0 : ($s->penalty_for_id === $p->payment_schedule_id ? 1 : 2);
                $order = $lines->sortBy($rang)->values();
            }
            foreach ($order as $s) {
                if ($amt <= 0) {
                    break;
                }
                $apply = min($amt, $rest[$s->id]);
                $out[$s->id] += $apply;
                $rest[$s->id] -= $apply;
                $amt -= $apply;
            }
        }

        return $this->allocationCache = $out;
    }

    /** Échéances prêtes à afficher (imputation calculée une seule fois). */
    public function scheduleRows()
    {
        return $this->schedules->each(fn ($s) => $s->setRelation('student', $this));
    }

    public function refreshAllocation(): void
    {
        $this->allocationCache = null;
        $this->unsetRelation('payments');
        $this->unsetRelation('schedules');
    }

    /** Prochaine échéance non soldée. */
    public function nextSchedule(): ?PaymentSchedule
    {
        return $this->scheduleRows()->first(fn (PaymentSchedule $s) => $s->remaining() > 0);
    }

    /* ---------- Séances ---------- */
    public function seancesQuery(?array $formationIds = null)
    {
        $ids = $formationIds ?? $this->enrollments()->where('status', 'en_cours')->pluck('formation_id')->all();

        return Seance::whereIn('formation_id', $ids)
            ->where(fn ($q) => $q->whereNull('promotion_id')->orWhere('promotion_id', $this->promotion_id))
            ->where('cancelled', false);
    }

    /** Taux de présence (%) sur les séances passées ; null quand aucune présence n'a été relevée. */
    public function attendanceRate(?int $formationId = null): ?int
    {
        $past = $this->seancesQuery($formationId ? [$formationId] : null)->where('ends_at', '<', now())->pluck('id');
        $releves = $past->isEmpty() ? 0 : $this->presences()->whereIn('seance_id', $past)->count();
        if (! $releves) {
            return null;
        }
        $ok = $this->presences()->whereIn('seance_id', $past)->whereIn('status', ['present', 'retard'])->count();

        return (int) round($ok / $past->count() * 100);
    }

    /** Progression (%) : séances réalisées / séances prévues. */
    public function progress(int $formationId): int
    {
        $q = $this->seancesQuery([$formationId]);
        $total = (clone $q)->count();

        return $total ? (int) round((clone $q)->where('ends_at', '<', now())->count() / $total * 100) : 0;
    }

    /** Conditions de certification d'une formation : [libellé => rempli ?]. */
    public function certificationChecks(Formation $f): array
    {
        $paid = $this->scheduleRows()->where('formation_id', $f->id)->every(fn ($s) => $s->remaining() === 0);
        $projects = $this->assignments()->whereHas('project', fn ($q) => $q->where('formation_id', $f->id))->get();
        $projectsOk = $projects->isNotEmpty() && $projects->every(fn ($a) => $a->status === 'valide');
        $seancesDone = $this->progress($f->id) >= 100;

        // Décision de l'administration : le relevé de présences garde ses vrais chiffres, et le registre reçoit cet intitulé-ci
        $assiduite = $this->formations->firstWhere('id', $f->id)?->pivot?->assiduite_validee_at
            ? ['Assiduité validée par l’administration' => true]
            : ['Assiduité d\'au moins '.self::MIN_ATTENDANCE.' %' => ($this->attendanceRate($f->id) ?? 0) >= self::MIN_ATTENDANCE];
        $checks = [
            'Formation soldée' => $paid,
            'Tous les projets validés' => $projectsOk,
            ...$assiduite,
            'Toutes les séances réalisées' => $seancesDone,
        ];
        $required = Quiz::where('formation_id', $f->id)->where('published', true)->where('required', true)->with('attempts')->get();
        if ($required->isNotEmpty()) {
            $checks['Quiz obligatoires réussis'] = $required->every(fn (Quiz $q) => $q->attempts->where('student_id', $this->id)->whereNotNull('submitted_at')->max('percent') >= $q->pass_percent);
        }
        if ($f->has_reco) {
            $checks['RECO 60 évalué'] = $this->recoProjects()->where('formation_id', $f->id)->where('status', 'evalue')->exists();
        }
        if ($this->stageRequis($f)) {
            $checks['Stage validé (convention et rapport)'] = $this->conventions()->where('formation_id', $f->id)->whereIn('status', Convention::ACQUIS)->exists();
        }

        if (\App\Services\ExcellenceService::concerne($this, $f)) {
            unset($checks['RECO 60 évalué']);   // remplacé par « Studio Creative ou RECO 60 »
            foreach (array_slice(app(\App\Services\ExcellenceService::class)->bilan($this, $f)['conditions'], 3) as [$label, $ok]) {
                $checks[$label] = $ok;
            }
        }

        return $checks;
    }

    /** Situation vis-à-vis du certificat : certifié, éligible ou en cours, avec les conditions remplies et manquantes. */
    public function eligibilite(Formation $f): array
    {
        if ($this->certificates->contains('formation_id', $f->id)) {
            return ['etat' => 'certifie', 'libelle' => 'Certificat délivré', 'ton' => 'info', 'icone' => 'fa-award', 'ok' => 0, 'total' => 0, 'checks' => [], 'manque' => []];
        }
        if (($this->formations->firstWhere('id', $f->id)?->pivot ?? null)?->certificat_ecarte_at) {
            return ['etat' => 'ecarte', 'libelle' => 'Retiré du suivi', 'ton' => 'mute', 'icone' => 'fa-user-slash', 'ok' => 0, 'total' => 0, 'checks' => [], 'manque' => []];
        }
        $checks = $this->eligibiliteCache[$f->id] ??= $this->certificationChecks($f);
        $manque = array_keys(array_filter($checks, fn ($ok) => ! $ok));

        return ($manque ? ['etat' => 'encours', 'libelle' => 'Éligibilité en cours', 'ton' => 'warn', 'icone' => 'fa-hourglass-half']
            : ['etat' => 'eligible', 'libelle' => 'Éligible au certificat', 'ton' => 'ok', 'icone' => 'fa-circle-check'])
            + ['ok' => count($checks) - count($manque), 'total' => count($checks), 'checks' => $checks, 'manque' => $manque];
    }

    /** Repère posé sur la photo : la formation la moins avancée décide. */
    public function repereEligibilite(): ?array
    {
        $e = $this->formations->map(fn ($f) => $this->eligibilite($f));

        return $e->firstWhere('etat', 'encours') ?? $e->firstWhere('etat', 'eligible') ?? $e->first();
    }

    /** Même repère pour les listes, gardé deux minutes : ces pages s'actualisent seules et affichent beaucoup d'étudiants. */
    public function repereCourt(): ?array
    {
        if ($this->status === 'abandon') {
            return null;
        }

        return \Illuminate\Support\Facades\Cache::remember('repere-elig:'.$this->id, 120, fn () => \Illuminate\Support\Arr::except($this->repereEligibilite() ?? [], 'checks')) ?: null;
    }

    public const RELANCE_SOLDE = 'Relance de paiement : ';

    /**
     * Relance du solde, identique par e-mail, par WhatsApp et en automatique. Le montant est tout ce qui reste à payer.
     * Échéance dépassée : notification officielle avec les sanctions ; sinon simple rappel. Null quand rien n'est dû.
     * « lignes » sert seulement à noter la date de relance.
     */
    public function relanceSolde(): ?array
    {
        if ($this->detteGelee()) {
            return null;
        }
        $lignes = $this->scheduleRows()->filter(fn ($x) => $x->remaining() > 0)->sortBy('due_on')->values();
        $solde = (int) $lignes->sum(fn ($x) => $x->remaining());
        if (! $solde) {
            return null;
        }
        $formations = $lignes->pluck('formation')->filter()->unique('id');
        $details = [$formations->count() > 1 ? 'Formations' : 'Formation' => $formations->map(fn ($f) => $f->short_name.' ('.$f->code.')')->implode(', ')];
        $retard = $lignes->filter(fn ($x) => $x->isPenalty() || $x->due_on->copy()->endOfDay()->isPast())->sortBy(fn ($x) => [$x->isPenalty() ? 1 : 0, $x->due_on])->values();
        $penalite = (int) $lignes->filter->isPenalty()->sum(fn ($x) => $x->remaining());
        $commun = ['total' => $solde, 'lignes' => $lignes, 'retard' => $retard->isNotEmpty()];

        if ($retard->isNotEmpty()) {
            $echu = (int) $retard->sum(fn ($x) => $x->remaining());

            return $commun + ['titre' => 'Notification de retard de paiement', 'libelle' => $penalite ? 'Total à régler' : 'Solde impayé', 'penalite' => $penalite,
                'intro' => 'Sauf erreur de notre part, votre situation financière auprès de l’École Virtuelle des Créatifs (EVC) présente un impayé dont l’échéance est désormais dépassée.',
                'details' => array_filter($details) + ($penalite ? ['Solde impayé' => fcfa($solde - $penalite), 'Pénalité de retard appliquée' => fcfa($penalite)] : []) + ['Date d’échéance' => $retard[0]->due_on->translatedFormat('j F Y')]
                    + ($echu < $solde ? ['Dont échéance dépassée' => fcfa($echu)] : []),   // le reste du solde n'est pas encore échu : on le dit
                'demande' => 'Nous vous demandons de régulariser votre situation dans les plus brefs délais, conformément à vos engagements financiers.',
                'rappel' => 'Nous vous rappelons que le non-respect des échéances de paiement expose l’étudiant aux sanctions suivantes :',
                'sanctions' => ['L’application de pénalités de retard ;', 'La suspension de ses accès à MyEVC et aux ressources pédagogiques ;',
                    'L’exclusion de l’EVC pouvant entraîner la perte définitive de ses accès et des avantages liés à son statut d’étudiant.'],
                'lien' => 'Pour régulariser votre situation, veuillez vous rendre sur votre espace étudiant :', 'bouton' => 'Régulariser ma situation',
                'suite' => 'Nous vous invitons à prendre cette notification au sérieux afin d’éviter l’application des sanctions prévues par le règlement intérieur.',
                'fin' => 'Si votre règlement a déjà été effectué, veuillez ne pas tenir compte de ce message.'];
        }
        // Rien n'est échu : pas de menace, mais la pénalité qui s'ajoutera dans les trois jours est annoncée.
        $montant = \App\Services\PenaltyService::montant();
        $depuis = Setting::get('penalite_depuis');
        $bientot = $montant && $depuis && $this->payments->isNotEmpty() ? $lignes->first(fn ($x) => $x->isSolde() && ! $x->penalty_waived_at
            && $x->due_on->toDateString() >= $depuis && $x->due_on->lte(now()->addDays(3))) : null;

        return $commun + ['titre' => 'Solde de votre scolarité à payer', 'libelle' => 'Solde à payer', 'penalite' => 0,
            'intro' => 'Sauf erreur de notre part, il vous reste '.fcfa($solde).' à payer pour solder votre scolarité.'
                .($bientot ? ' Après le '.$bientot->due_on->translatedFormat('j F Y').', une pénalité de '.fcfa($montant).' s’ajoute.' : ''),
            'details' => array_filter($details), 'demande' => null, 'rappel' => null, 'sanctions' => [],
            'lien' => 'Pour payer votre solde, rendez-vous sur votre espace étudiant :', 'bouton' => 'Payer mon solde', 'suite' => null,
            'fin' => 'Si votre règlement a déjà été effectué, veuillez ne pas tenir compte de ce message.'];
    }

    /** Cloche et e-mail de relance ; l'automatique attend ensuite 7 jours. */
    public function envoyerRelanceSolde(array $r, bool $auto = false): void
    {
        $this->user->notify(new \App\Notifications\Avis($r['titre'], $r['libelle'].' : '.fcfa($r['total']).'. '.$r['intro'], route('etudiant.paiements'), 'fa-wallet', $r['retard'] ? 'bad' : 'warn', true,
            ['nom' => $this->firstName(), 'categorie' => 'VOTRE SCOLARITÉ À L’EVC', 'introduction' => $r['intro'], 'libelleMiseEnAvant' => mb_strtoupper($r['libelle']), 'miseEnAvant' => fcfa($r['total']),
                'details' => $r['details'], 'demande' => $r['demande'], 'rappel' => $r['rappel'], 'sanctions' => $r['sanctions'], 'conseil' => implode("\n\n", array_filter([$r['suite'], $r['fin']])),
                'actionLabel' => $r['bouton'], 'expediteur' => 'L’Administration de l’EVC', 'signature' => 'École Virtuelle des Créatifs']));
        PaymentSchedule::whereIn('id', $r['lignes']->pluck('id'))->update(['reminded_at' => now()]);
        AuditLog::record(self::RELANCE_SOLDE.'e-mail'.($auto ? ' automatique' : ''), $this->matricule.' — '.fcfa($r['total']));
    }

    /** Même texte, mis en forme pour WhatsApp : *gras*, puces et lien seul sur sa ligne. */
    public function relanceSoldeWhatsapp(?array $r = null): ?string
    {
        if (! $r ??= $this->relanceSolde()) {
            return null;
        }
        $details = collect($r['details'])->map(fn ($v, $k) => '• '.$k.' : *'.$v.'*')->values();
        $rang = collect($r['details'])->keys()->search(fn ($k) => str_starts_with($k, $r['penalite'] ? 'Pénalité' : 'Formation'));   // le total suit la pénalité, sinon la formation
        $details->splice($rang === false ? 0 : $rang + 1, 0, ['• '.$r['libelle'].' : *'.fcfa($r['total']).'*']);

        return \App\Support\Whatsapp::lien($this->user->phone, $this->country, implode("\n\n", array_filter([
            '*'.mb_strtoupper($r['titre']).'*', 'Bonjour '.$this->firstName().',', $r['intro'], $details->implode("\n"), $r['demande'],
            $r['rappel'] ? $r['rappel']."\n".collect($r['sanctions'])->map(fn ($x) => '• '.$x)->implode("\n") : null,
            $r['lien']."\n".route('etudiant.paiements'), $r['suite'], $r['fin'], "*L’Administration de l’EVC*\nÉcole Virtuelle des Créatifs"])));
    }

    /**
     * Relances automatiques de paiement déjà parties, de la plus récente à la plus ancienne. Les envois faits avant leur
     * inscription au journal sont retrouvés dans les notifications de l'étudiant ; un même passage ne compte qu'une fois.
     *
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, \Illuminate\Support\Carbon>>
     */
    public static function relancesAutomatiques(\Illuminate\Support\Collection $etudiants): \Illuminate\Support\Collection
    {
        $journal = AuditLog::where('action', self::RELANCE_SOLDE.'e-mail automatique')->get(['subject', 'created_at'])->groupBy(fn ($l) => explode(' — ', (string) $l->subject)[0]);
        $avis = \Illuminate\Notifications\DatabaseNotification::where('type', \App\Notifications\Avis::class)->where('notifiable_type', (new User)->getMorphClass())
            ->whereIn('notifiable_id', $etudiants->pluck('user_id'))->where('data', 'like', '%fa-wallet%')->get()
            ->filter(fn ($n) => in_array($n->data['title'] ?? '', ['Paiement en retard', 'Paiement à venir'], true))->groupBy('notifiable_id');

        return $etudiants->mapWithKeys(fn ($s) => [$s->id => collect($journal->get($s->matricule))->pluck('created_at')->concat(collect($avis->get($s->user_id))->pluck('created_at'))
            ->sortDesc()->unique(fn ($d) => $d->format('Y-m-d H:i'))->values()]);
    }

    /** Prochain e-mail automatique de solde (« evc:relances », chaque jour à 8 h 30), null si aucun n'est prévu. */
    public function prochaineRelanceSolde(): ?\Illuminate\Support\Carbon
    {
        if ($this->status !== 'actif' || $this->detteGelee()) {
            return null;
        }
        $jour = $this->scheduleRows()->filter(fn ($x) => $x->remaining() > 0)
            ->map(fn ($x) => collect([$x->due_on->copy()->subDays(3)->startOfDay(), $x->reminded_at?->copy()->addDays(7), now()])->filter()->max())->min();
        if (! $jour) {
            return null;
        }
        $passage = $jour->copy()->setTime(8, 30);

        return $passage->lt($jour) ? $passage->addDay() : $passage;
    }

    public const RAPPEL = 'Rappel étudiant : ';

    /** Projets ouverts dont la date est passée, du plus ancien au plus récent. */
    public function projetsEnRetard(): \Illuminate\Support\Collection
    {
        return $this->assignments->filter(fn ($a) => $a->isLate())->sortBy('due_on')->values();
    }

    /**
     * Contenu du rappel, identique par e-mail et par WhatsApp. Dans l'ordre : projets en retard, projets à rendre,
     * puis conditions manquantes pour le certificat. Null quand il n'y a rien à rappeler.
     */
    public function rappel(): ?array
    {
        if ($this->status !== 'actif' || $this->isReadOnly()) {
            return null;
        }
        $retard = $this->projetsEnRetard();
        $projets = $retard->isNotEmpty() ? $retard : $this->assignments->whereIn('status', Assignment::OPEN)->sortBy('due_on')->values();
        if ($projets->isNotEmpty()) {
            $n = $projets->count();
            $un = $n === 1;

            return ['retard' => $retard->isNotEmpty(), 'n' => $n,
                'titre' => $retard->isNotEmpty() ? ($un ? 'Votre projet est en retard' : 'Vous avez '.$n.' projets en retard') : ($un ? 'Votre projet est à rendre bientôt' : 'Vous avez '.$n.' projets à rendre'),
                'intro' => $retard->isNotEmpty()
                    ? ($un ? 'La date de rendu de votre projet est passée et nous ne l’avons pas encore reçu.' : 'La date de rendu de '.$n.' de vos projets est passée et nous ne les avons pas encore reçus.')
                    : ($un ? 'Un projet vous attend dans votre espace.' : $n.' projets vous attendent dans votre espace.'),
                'details' => $projets->take(6)->mapWithKeys(fn ($a) => [$a->project->title => 'À rendre le '.$a->due_on->translatedFormat('j F Y').' ('.mb_strtolower($a->dueText()).')'])->all(),
                'suite' => ($retard->isNotEmpty() ? 'Rendez '.($un ? 'ce projet' : 'ces projets').' dès que possible : t' : 'T').'ous les projets doivent être validés pour obtenir votre certificat. Si quelque chose vous bloque, dites-le-nous : votre formateur peut vous aider.',
                'bouton' => $un ? 'Ouvrir mon projet' : 'Voir mes projets', 'url' => $un ? route('etudiant.projet', $projets[0]) : route('etudiant.projets')];
        }
        $manque = $this->formations->filter(fn ($f) => $this->eligibilite($f)['manque'])->mapWithKeys(fn ($f) => [$f->short_name => implode(', ', $this->eligibilite($f)['manque'])]);

        return $manque->isEmpty() ? null : ['retard' => false, 'n' => $manque->count(), 'titre' => 'Ce qu’il vous reste pour votre certificat',
            'intro' => 'Votre certificat approche. Voici les conditions qu’il vous reste à remplir.', 'details' => $manque->all(),
            'suite' => 'Une question sur une de ces conditions ? Écrivez-nous, nous vous guiderons.', 'bouton' => 'Voir mon éligibilité', 'url' => route('etudiant.certificat')];
    }

    public function rappelWhatsapp(?array $r = null): ?string
    {
        $r ??= $this->rappel();

        return $r ? \App\Support\Whatsapp::lien($this->user->phone, $this->country, 'Bonjour '.$this->firstName().",\n\nIci l’École Virtuelle des Créatifs. ".$r['intro']."\n\n"
            .collect($r['details'])->map(fn ($v, $k) => '• '.$k.' : '.$v)->implode("\n")."\n\n".$r['suite']."\n\n".$r['bouton'].' : '.$r['url']) : null;
    }

    public function isEligible(Formation $f): bool
    {
        return ! in_array(false, $this->certificationChecks($f), true);
    }
}
