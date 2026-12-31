<?php

namespace App\Models;

use App\Services\Radar\Reglages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Annonce repérée par le Radar Job EVC, en attente de tri par l'administration. */
class JobLead extends Model
{
    public const SEUIL = 50;

    /** Note minimale pour « À trier », réglable dans l'administration. */
    public static function seuil(): int
    {
        return (int) Reglages::get('note_min');
    }

    protected $guarded = ['id'];

    protected $casts = ['formations' => 'array', 'raisons' => 'array', 'remote' => 'boolean', 'published_on' => 'date', 'expires_on' => 'date'];

    public function offer(): BelongsTo
    {
        return $this->belongsTo(JobOffer::class, 'job_offer_id');
    }

    public function scopeATrier($q)
    {
        return $q->where('status', 'nouvelle')->where('score', '>=', self::seuil())->enCours();
    }

    /** Annonces montrées à l'équipe : nos métiers, plus tout ce qu'elle a déjà classé. */
    public function scopeVisible($q)
    {
        return $q->where('status', '!=', 'doublon')->where(fn ($w) => $w->where('score', '>', 0)->orWhere('status', '!=', 'nouvelle'));
    }

    public function scopeZone($q, string $zone)
    {
        $cles = array_keys(array_filter(Reglages::sources(), fn ($s) => $s[5] === $zone));

        return match ($zone) {
            'teletravail' => $q->where('remote', true)->whereNotIn('source', ['codeur', 'freelancer']),
            'ci' => $q->where('remote', false)->where(fn ($w) => $w->whereIn('source', $cles)->orWhereNotIn('source', array_keys(Reglages::sources()))),
            default => $q->whereIn('source', $cles),
        };
    }

    public function scopeEnCours($q)
    {
        return $q->where(fn ($w) => $w->whereNull('expires_on')->orWhere('expires_on', '>=', now()->toDateString()));
    }

    public function sourceNom(): string
    {
        return Reglages::sources()[$this->source][0] ?? ['linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'indeed' => 'Indeed', 'emploici' => 'Emploi.ci', 'whatsapp' => 'WhatsApp'][$this->source] ?? 'Ajout manuel';
    }

    public function ton(): string
    {
        return $this->score >= 75 ? 'fort' : ($this->score >= self::seuil() ? 'moyen' : 'faible');
    }
}
