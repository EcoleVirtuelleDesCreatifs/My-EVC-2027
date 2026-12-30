<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $guarded = ['id'];

    public const METHODS = ['Orange Money', 'MTN MoMo', 'Moov Money', 'Wave', 'Espèces', 'Virement bancaire'];

    protected function casts(): array
    {
        return ['paid_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(PaymentSchedule::class, 'payment_schedule_id');
    }

    /** Référence affichable : les marqueurs techniques internes (import legacy…) sont masqués. */
    public function publicTransactionRef(): ?string
    {
        $ref = $this->transaction_ref;

        return $ref && ! str_starts_with($ref, 'import-') ? $ref : null;
    }

    /** Encaissé par XPaye : l'argent a réellement été reçu, la ligne ne se modifie pas à la main. */
    public function enLigne(): bool
    {
        return OnlinePayment::where('payment_id', $this->id)->exists();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public static function nextReceiptNumber(): string
    {
        $prefix = 'REC-'.now()->year.'-';
        $last = static::where('receipt_number', 'like', $prefix.'%')->orderByDesc('receipt_number')->value('receipt_number');

        // Le numéro d'un reçu supprimé n'est jamais redonné à un autre versement.
        $supprime = (string) Setting::get('recu_dernier_supprime');
        $last = str_starts_with($supprime, $prefix) ? max((string) $last, $supprime) : $last;

        return $prefix.str_pad((string) ((int) substr((string) $last, -4) + 1), 4, '0', STR_PAD_LEFT);
    }
}
