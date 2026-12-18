<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** RECO 60 : projet professionnel réel mené pendant 60 jours (CM, GIA). */
class RecoProject extends Model
{
    protected $guarded = ['id'];

    public const DAYS = 60;

    public const STATUSES = ['en_cours' => ['En cours', 'info'], 'rendu' => ['Rapport rendu', 'warn'], 'evalue' => ['Évalué', 'ok'], 'interrompu' => ['Interrompu', 'mute']];

    /** Statuts qui occupent l'entreprise. */
    public const OPEN = ['en_cours', 'rendu'];

    public const APPRECIATIONS = ['Excellent', 'Très bien', 'Acquis', 'À renforcer'];

    /** Étapes proposées à la création, par formation. */
    public const TEMPLATES = [
        'CM' => [['t' => 'Création de l\'identité du projet', 'd' => 'Nom, logo, positionnement, cible'], ['t' => 'Configuration des canaux', 'd' => 'Facebook, Instagram, TikTok, WhatsApp Business'],
            ['t' => 'Plan d\'action et calendrier', 'd' => 'Calendrier éditorial, campagnes'], ['t' => 'Exécution et suivi des KPI', 'd' => 'Publications, campagnes, résultats'], ['t' => 'Rapport final', 'd' => 'Bilan chiffré et recommandations']],
        'GIA' => [['t' => 'Création du projet professionnel', 'd' => 'Fiche projet et objectifs'], ['t' => 'Dépôt des livrables', 'd' => 'Fichier stocks, factures, présentation'],
            ['t' => 'Suivi des activités', 'd' => 'Journal hebdomadaire'], ['t' => 'Soutenance', 'd' => 'Présentation devant le formateur'], ['t' => 'Rapport final', 'd' => 'Rapport écrit de 10 pages']],
        'default' => [['t' => 'Cadrage du projet', 'd' => 'Objectifs et livrables'], ['t' => 'Réalisation', 'd' => 'Journal d\'activités'], ['t' => 'Rapport final', 'd' => 'Bilan']],
    ];

    protected function casts(): array
    {
        return ['steps' => 'array', 'kpis' => 'array', 'started_on' => 'date', 'submitted_at' => 'datetime', 'evaluated_at' => 'datetime',
            'assigned_at' => 'datetime', 'manager_confirmed_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RecoEntry::class)->orderByDesc('entry_date')->orderByDesc('id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(RecoCompany::class, 'reco_company_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(RecoTask::class)->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(RecoAttendance::class)->orderByDesc('day');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(RecoReview::class);
    }

    public function bilan(string $moment): ?RecoReview
    {
        return $this->reviews->firstWhere('moment', $moment);
    }

    /** Projet à afficher à l'étudiant : le plus récent qui n'a pas été interrompu. */
    public static function pour(int $studentId, int $formationId): ?self
    {
        return static::where('student_id', $studentId)->where('formation_id', $formationId)->where('status', '!=', 'interrompu')->latest('id')->first();
    }

    /** Ouvert à l'étudiant : entreprise attribuée, ou RECO déjà rendu (consultation). */
    public function estOuvert(): bool
    {
        return $this->status !== 'interrompu' && ($this->reco_company_id || $this->status !== 'en_cours');
    }

    /** Formations dont le RECO 60 est ouvert à cet étudiant. */
    public static function ouvertsPour(int $studentId): Collection
    {
        return static::where('student_id', $studentId)->get()->filter->estOuvert()->pluck('formation_id')->unique()->values();
    }

    public function tasksDone(): int
    {
        return $this->tasks->where('status', 'termine')->count();
    }

    /** Jours de présence confirmés par le responsable (présent ou en retard). */
    public function daysPresent(): int
    {
        return $this->attendances->whereNotNull('confirmed_at')->whereIn('status', ['present', 'retard'])->count();
    }

    /** Éléments en attente d'une confirmation du responsable. */
    public function aConfirmer(): int
    {
        return $this->tasks->where('status', 'a_confirmer')->count() + $this->attendances->whereNull('confirmed_at')->count()
            + $this->entries->whereNull('confirmed_at')->count() + ($this->status === 'rendu' && ! $this->manager_confirmed_at ? 1 : 0);
    }

    /** Dernière action de l'étudiant : pointage, tâche rendue ou activité du journal. */
    public function lastActivity(): ?Carbon
    {
        return collect([$this->attendances->whereNotNull('checked_at')->max('checked_at'), $this->tasks->max('submitted_at'), $this->entries->max('created_at')])->filter()->max();
    }

    public function isInactive(int $days = 7): bool
    {
        return $this->status === 'en_cours' && $this->reco_company_id && ($this->lastActivity() ?? $this->started_on)->lt(now()->subDays($days)->startOfDay());
    }

    /** Alertes affichées dans le suivi. */
    public function alerts(): array
    {
        if (! in_array($this->status, self::OPEN, true)) {
            return [];
        }
        $late = $this->tasks->filter->isLate()->count();

        return array_values(array_filter([
            ! $this->reco_company_id ? 'Aucune entreprise attribuée' : null,
            $this->isInactive() ? 'Aucune activité depuis 7 jours' : null,
            $late ? $late.' tâche'.($late > 1 ? 's' : '').' en retard' : null,
            $this->status === 'en_cours' && $this->endsOn()->endOfDay()->isPast() ? '60 jours écoulés, rapport non rendu' : null,
        ]));
    }

    public function evaluator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by');
    }

    /** Jour du projet (1 à 60). */
    public function day(): int
    {
        return max(1, min(self::DAYS, (int) $this->started_on->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1));
    }

    /** Les 60 jours du projet : [date, état]. États : present, retard, absent, attente, vide (passé sans pointage), futur. */
    public function frise(): Collection
    {
        $parJour = $this->attendances->keyBy(fn ($a) => $a->day->toDateString());

        return collect(range(0, self::DAYS - 1))->map(function ($i) use ($parJour) {
            $jour = $this->started_on->copy()->addDays($i);
            $a = $parJour->get($jour->toDateString());

            return ['jour' => $jour, 'etat' => $a ? ($a->confirmed_at ? $a->status : 'attente') : ($jour->isFuture() || $jour->isToday() ? 'futur' : 'vide')];
        });
    }

    public function endsOn()
    {
        return $this->started_on->copy()->addDays(self::DAYS - 1);
    }

    public function stepsDone(): int
    {
        return collect($this->steps)->where('done', true)->count();
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status][0];
    }

    public function statusTone(): string
    {
        return self::STATUSES[$this->status][1];
    }
}
