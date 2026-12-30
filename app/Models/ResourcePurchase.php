<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Achat d'un livre payant : déclaré par l'étudiant, confirmé par l'administration, qui ouvre alors le téléchargement. */
class ResourcePurchase extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['en_attente' => ['À vérifier', 'warn'], 'valide' => ['Payé', 'ok'], 'refuse' => ['Refusé', 'bad']];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function reference(): string
    {
        return 'LIV-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
