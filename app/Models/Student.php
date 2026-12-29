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

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'access_until' => 'date'];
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
        return $this->belongsToMany(Formation::class, 'enrollments')->withPivot(['mode', 'status', 'promotion_id'])->orderBy('position');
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

    /** Fin de l'accès complet : date de prolongation fixée par l'administration, sinon fin de la dernière session suivie. */
    public function accessEndsOn(): ?\Illuminate\Support\Carbon
    {
        if (! $this->accessEndComputed) {
            $this->accessEndComputed = true;
            $ids = $this->enrollments()->pluck('promotion_id')->map(fn ($id) => $id ?? $this->promotion_id)->push($this->promotion_id)->filter()->unique();
            $end = Promotion::whereIn('id', $ids)->max('ends_on');
            $this->accessEndCache = $this->access_until?->copy() ?? ($end ? \Illuminate\Support\Carbon::parse($end) : null);
        }

        return $this->accessEndCache?->copy();
    }

    /** Formation terminée : connexion possible, consultation seule, messagerie uniquement. */
    public function isReadOnly(): bool
    {
        return ($end = $this->accessEndsOn()) !== null && $end->endOfDay()->isPast();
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
    public function discounts()
    {
        return $this->hasMany(Discount::class);
    }

    public function totalDue(): int
    {
        return (int) $this->schedules->sum('amount');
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
                $order = collect([$lines->firstWhere('id', $p->payment_schedule_id)])
                    ->merge($lines->reject(fn ($s) => $s->id === $p->payment_schedule_id));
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
        $ids = $formationIds ?? $this->formations->pluck('id')->all();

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

        $checks = [
            'Formation soldée' => $paid,
            'Tous les projets validés' => $projectsOk,
            'Assiduité d\'au moins '.self::MIN_ATTENDANCE.' %' => ($this->attendanceRate($f->id) ?? 0) >= self::MIN_ATTENDANCE,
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

        return $checks;
    }

    public function isEligible(Formation $f): bool
    {
        return ! in_array(false, $this->certificationChecks($f), true);
    }
}
