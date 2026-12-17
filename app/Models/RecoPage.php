<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Page ou compte d'une entreprise géré pendant le RECO 60. */
class RecoPage extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['followers_start' => 'integer', 'followers_now' => 'integer', 'followers_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(RecoCompany::class, 'reco_company_id');
    }

    /** Abonnés gagnés depuis le départ, null tant qu'une des deux valeurs manque. */
    public function gain(): ?int
    {
        return $this->followers_start === null || $this->followers_now === null ? null : $this->followers_now - $this->followers_start;
    }

    public function label(): string
    {
        return $this->platform.' · '.$this->name;
    }
}
