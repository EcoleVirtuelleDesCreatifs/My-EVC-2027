<?php

namespace App\Models;

use App\Support\Excellence;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Studio Intensif : un passage individuel de 2 h 30, face à un brief. */
class StudioIntensif extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['convoque' => ['Convoqué', 'info'], 'report_demande' => ['Report demandé', 'warn'], 'evalue' => ['Évalué', 'ok'], 'absent' => ['Absent', 'bad']];

    /** Passage encore à venir ou à évaluer. */
    public const OUVERTS = ['convoque', 'report_demande'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'report_demande_at' => 'datetime', 'rappel_at' => 'datetime', 'evalue_at' => 'datetime', 'report_utilise' => 'boolean', 'notes' => 'array'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function note(): ?int
    {
        return $this->status === 'evalue' ? Excellence::total($this->notes, Excellence::INTENSIF) : null;
    }

    public function finit(): Carbon
    {
        return $this->starts_at->copy()->addMinutes(array_sum(Excellence::DEROULE));
    }

    /** Le brief reste secret jusqu'à la fin de l'entretien, le jour J. */
    public function briefVisible(): bool
    {
        return in_array($this->status, ['convoque', 'evalue'], true) && $this->starts_at->copy()->addMinutes(Excellence::DEROULE['Entretien'])->isPast();
    }

    public function peutDemanderReport(): bool
    {
        return $this->status === 'convoque' && ! $this->report_utilise && $this->starts_at->isFuture();
    }
}
