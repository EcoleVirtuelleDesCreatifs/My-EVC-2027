<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobOffer extends Model
{
    public const CONTRATS = ['CDI', 'CDD', 'Stage', 'Freelance', 'Alternance', 'Temps partiel', 'Bénévolat'];
    public const STATUTS = ['brouillon' => 'Brouillon', 'publiee' => 'Publiée', 'cloturee' => 'Clôturée'];

    protected $fillable = ['title', 'company', 'location', 'contract_type', 'salary', 'description', 'external_url', 'status', 'published_at', 'expires_on', 'created_by'];

    protected $casts = ['published_at' => 'datetime', 'expires_on' => 'date'];

    public function targets(): HasMany
    {
        return $this->hasMany(JobOfferTarget::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Offres visibles pour l'étudiant : publiées, non expirées, ciblant tous, sa formation ou lui-même. */
    public function scopeVisibleFor($q, Student $s)
    {
        $fids = $s->formations->pluck('id');

        return $q->where('status', 'publiee')
            ->where(fn ($w) => $w->whereNull('expires_on')->orWhere('expires_on', '>=', now()->toDateString()))
            ->where(function ($w) use ($s, $fids) {
                $w->whereDoesntHave('targets')
                    ->orWhereHas('targets', fn ($t) => $t->where('target_type', 'student')->where('target_id', $s->id))
                    ->orWhereHas('targets', fn ($t) => $t->where('target_type', 'formation')->whereIn('target_id', $fids));
            });
    }

    /** Offres montrées sur le site public : publiées, en cours, et jamais celles réservées à des étudiants précis. */
    public function scopePubliques($q)
    {
        return $q->where('status', 'publiee')
            ->where(fn ($w) => $w->whereNull('expires_on')->orWhere('expires_on', '>=', now()->toDateString()))
            ->whereDoesntHave('targets', fn ($t) => $t->where('target_type', 'student'));
    }

    public function isPublished(): bool
    {
        return $this->status === 'publiee' && (! $this->expires_on || $this->expires_on->isFuture());
    }

    /** Ciblage en texte lisible : « Tous les étudiants », « 2 formations », « 3 étudiants ». */
    public function targetLabel(): string
    {
        $f = $this->targets->where('target_type', 'formation')->count();
        $e = $this->targets->where('target_type', 'student')->count();
        if (! $f && ! $e) {
            return 'Tous les étudiants';
        }
        $parts = [];
        if ($f) {
            $parts[] = $f.' formation'.($f > 1 ? 's' : '');
        }
        if ($e) {
            $parts[] = $e.' étudiant'.($e > 1 ? 's' : '');
        }

        return implode(' + ', $parts);
    }

    /** Étudiants destinataires de l'offre (pour les notifications de publication). */
    public function recipients(): \Illuminate\Support\Collection
    {
        $targets = $this->targets;
        if ($targets->isEmpty()) {
            return Student::with('user')->get();
        }
        $fids = $targets->where('target_type', 'formation')->pluck('target_id');
        $sids = $targets->where('target_type', 'student')->pluck('target_id');

        return Student::with('user')
            ->where(fn ($q) => $q->whereIn('id', $sids)
                ->orWhereHas('formations', fn ($f) => $f->whereIn('formations.id', $fids)))
            ->get();
    }
}
