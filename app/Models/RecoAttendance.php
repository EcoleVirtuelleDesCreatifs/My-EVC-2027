<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pointage : une ligne par étudiant et par jour, confirmée ou corrigée par le responsable. */
class RecoAttendance extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['present' => ['Présent', 'ok'], 'retard' => ['Retard', 'warn'], 'absent' => ['Absent', 'bad']];

    protected function casts(): array
    {
        return ['day' => 'date:Y-m-d', 'checked_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(RecoProject::class, 'reco_project_id');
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
