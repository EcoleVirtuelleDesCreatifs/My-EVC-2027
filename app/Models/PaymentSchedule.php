<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentSchedule extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'reminded_at' => 'datetime', 'penalty_waived_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function formation(): BelongsTo
    {
        return $this->belongsTo(Formation::class);
    }

    public function isPenalty(): bool
    {
        return $this->penalty_for_id !== null;
    }

    public function isSolde(): bool
    {
        return ! $this->isPenalty() && str_starts_with($this->label, 'Solde');
    }

    /** Pénalité liée à cette échéance et encore due. */
    public function penaltyDue(): int
    {
        return (int) $this->student->scheduleRows()->firstWhere('penalty_for_id', $this->id)?->remaining();
    }

    /** Montant réglé sur cette échéance : les versements sont imputés aux échéances les plus anciennes d'abord. */
    public function paid(): int
    {
        return $this->student->allocation()[$this->id] ?? 0;
    }

    public function remaining(): int
    {
        return max(0, $this->amount - $this->paid());
    }

    /** [libellé, ton] : Payée, En retard, Partielle, À venir. */
    public function state(): array
    {
        return match (true) {
            $this->remaining() === 0 => ['Payée', 'ok'],
            $this->isPenalty() => ['À régler', 'bad'],
            $this->due_on->endOfDay()->isPast() => ['En retard', 'bad'],
            $this->paid() > 0 => ['Partielle', 'warn'],
            default => ['À venir', 'mute'],
        };
    }
}
