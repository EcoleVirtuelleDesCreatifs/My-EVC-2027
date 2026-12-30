<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Paiement en ligne passé par XPaye. Il ne devient un achat de livre ou un versement qu'une fois confirmé par XPaye. */
class OnlinePayment extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = [
        'cree' => ['Commencé', 'mute'], 'en_cours' => ['En attente', 'warn'], 'reussi' => ['Payé', 'ok'], 'echoue' => ['Échoué', 'bad'],
        'expire' => ['Expiré', 'mute'], 'annule' => ['Annulé', 'mute'], 'a_verifier' => ['À vérifier', 'bad'],
    ];

    public const OUVERTS = ['cree', 'en_cours'];

    protected function casts(): array
    {
        return ['livemode' => 'boolean', 'expires_at' => 'datetime', 'paid_at' => 'datetime', 'delivery' => 'array'];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(Resource::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(PaymentSchedule::class, 'payment_schedule_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(ResourcePurchase::class, 'resource_purchase_id');
    }

    /** Étudiant, ou acheteur extérieur venu par un lien partagé. */
    public function acheteur(): string
    {
        return $this->student?->name ?? (string) $this->buyer_name;
    }

    /** Page de suivi : dans l'espace étudiant, ou adresse privée pour un acheteur sans compte. */
    public function suivi(): string
    {
        return $this->student_id ? route('etudiant.paiement.retour', $this) : route('livre.commande', $this->buyer_token);
    }

    /** Prix du livre ou montant de la tranche, hors frais de paiement. */
    public function prix(): int
    {
        return (int) ($this->price ?? $this->amount);
    }

    public function objet(): string
    {
        if ($this->kind === 'formation') {
            return 'Formation : '.($this->schedule?->label ?? 'versement');
        }

        return ($this->support === 'papier' ? 'Livre imprimé : ' : 'Livre : ').($this->resource?->title ?? 'retiré').($this->quantity > 1 ? ' × '.$this->quantity : '');
    }

    /** « wave_ci » → « Wave ». */
    public function moyen(): string
    {
        return match (true) {
            ! $this->method => 'XPaye', str_starts_with($this->method, 'wave') => 'Wave', str_starts_with($this->method, 'orange') => 'Orange Money',
            str_starts_with($this->method, 'mtn') => 'MTN MoMo', str_starts_with($this->method, 'moov') => 'Moov Money', $this->method === 'card' => 'Carte bancaire',
            default => ucfirst(str_replace('_', ' ', $this->method)),
        };
    }
}
