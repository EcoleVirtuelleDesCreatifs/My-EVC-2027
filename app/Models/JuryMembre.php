<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Membre du jury : une adresse e-mail suffit, aucun compte à créer. */
class JuryMembre extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(StudioEvaluation::class);
    }

    public function scopePour(Builder $q, int $formationId): void
    {
        $q->where('actif', true)->where(fn ($w) => $w->whereNull('formation_id')->orWhere('formation_id', $formationId))->orderBy('nom');
    }
}
