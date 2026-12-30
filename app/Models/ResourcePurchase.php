<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Achat d'un livre payant : déclaré par l'étudiant, confirmé par l'administration, qui ouvre alors le téléchargement. */
class ResourcePurchase extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = ['en_attente' => ['À vérifier', 'warn'], 'valide' => ['Payé', 'ok'], 'refuse' => ['Refusé', 'bad']];

    public const LIVRAISON = ['a_preparer' => ['À préparer', 'warn'], 'expedie' => ['Expédiée', 'lav'], 'livre' => ['Livrée', 'ok']];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'delivery' => 'array', 'shipped_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Paiement XPaye à l'origine de l'achat ; absent si l'achat a été confirmé à la main. */
    public function onlinePayment(): HasOne
    {
        return $this->hasOne(OnlinePayment::class)->where('status', 'reussi');
    }

    public function papier(): bool
    {
        return $this->support === 'papier';
    }

    /** « Expédiée » devient « Prête à retirer » pour un retrait sur place. */
    public function etatLivraison(): string
    {
        $retrait = $this->delivery['retrait'] ?? false;

        return match ($this->delivery_status) {
            'expedie' => $retrait ? 'Prête à retirer' : 'Expédiée', 'livre' => $retrait ? 'Retirée' : 'Livrée', default => 'En préparation',
        };
    }

    /** Étudiant, ou acheteur extérieur venu par un lien partagé. */
    public function acheteur(): string
    {
        return $this->student?->name ?? (string) $this->buyer_name;
    }

    public function reference(): string
    {
        return 'LIV-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
