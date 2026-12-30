<?php

namespace App\Models;

use App\Support\Excellence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudioMembre extends Model
{
    protected $guarded = ['id'];

    public function groupe(): BelongsTo
    {
        return $this->belongsTo(StudioGroupe::class, 'studio_groupe_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** 60 % projet, 40 % part personnelle ; connue seulement après la délibération. */
    public function note(): ?float
    {
        $p = $this->groupe->noteProjet();

        return $this->groupe->status === 'evalue' && $p !== null && $this->note_perso !== null
            ? round(($p * Excellence::PART_PROJET + $this->note_perso * (100 - Excellence::PART_PROJET)) / 100, 1) : null;
    }

    public function valide(): bool
    {
        return $this->note() !== null && $this->note() >= Excellence::SEUIL && $this->note_perso >= Excellence::SEUIL_PERSO;
    }
}
