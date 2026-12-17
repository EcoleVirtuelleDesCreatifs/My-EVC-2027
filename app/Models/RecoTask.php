<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tâche donnée par le responsable de l'entreprise, faite par l'étudiant puis confirmée par le responsable. */
class RecoTask extends Model
{
    protected $guarded = ['id'];

    protected $attributes = ['status' => 'a_faire'];

    public const STATUSES = ['a_faire' => ['À faire', 'mute'], 'en_cours' => ['En cours', 'info'], 'a_confirmer' => ['À confirmer', 'warn'], 'termine' => ['Terminé', 'ok']];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'submitted_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(RecoProject::class, 'reco_project_id');
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(RecoPage::class, 'reco_page_id');
    }

    /** En retard : échéance passée alors que l'étudiant n'a pas encore rendu la tâche. */
    public function isLate(): bool
    {
        return $this->due_on && $this->due_on->copy()->endOfDay()->isPast() && in_array($this->status, ['a_faire', 'en_cours'], true);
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
