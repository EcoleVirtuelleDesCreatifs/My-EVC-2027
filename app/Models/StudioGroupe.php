<?php

namespace App\Models;

use App\Support\Excellence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Studio Creative : un groupe d'étudiants, son projet, son dépôt et l'évaluation du jury. */
class StudioGroupe extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['ouvert' => ['En création', 'info'], 'depose' => ['Déposé, à contrôler', 'warn'], 'a_corriger' => ['À corriger', 'bad'], 'jury' => ['Au jury', 'warn'], 'evalue' => ['Évalué', 'ok']];

    /** L'étudiant peut déposer ou remplacer le projet. */
    public const DEPOT = ['ouvert', 'depose', 'a_corriger'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'depose_at' => 'datetime', 'jury_at' => 'datetime', 'jury_due_at' => 'datetime', 'jury_rappel_at' => 'datetime', 'evalue_at' => 'datetime', 'notes' => 'array', 'controles' => 'array'];
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function membres(): HasMany
    {
        return $this->hasMany(StudioMembre::class);
    }

    public function noteProjet(): ?int
    {
        return Excellence::total($this->notes, Excellence::STUDIO);
    }

    public function enRetard(): bool
    {
        return in_array($this->status, ['ouvert', 'a_corriger'], true) && $this->due_on && $this->due_on->copy()->endOfDay()->isPast();
    }

    /** 80/100 et les cinq contrôles cochés : le projet peut être montré au public. */
    public function presentable(): bool
    {
        return $this->status === 'evalue' && $this->noteProjet() >= Excellence::SEUIL_PUBLIC && count(array_filter($this->controles ?? [])) === count(Excellence::CONTROLES);
    }
}
