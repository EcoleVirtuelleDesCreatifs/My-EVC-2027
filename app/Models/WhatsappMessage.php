<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsappMessage extends Model
{
    protected $table = 'whatsapp_messages';

    protected $guarded = ['id'];

    protected $casts = ['lu_le' => 'datetime'];

    public const STATUTS = ['encours' => 'Envoi en cours', 'envoye' => 'Envoyé', 'livre' => 'Reçu', 'lu' => 'Lu', 'echec' => 'Non remis'];

    public function auteur()
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    public static function nonLus(): int
    {
        return self::where('sens', 'recu')->whereNull('lu_le')->distinct()->count('numero');
    }

    /** WhatsApp laisse écrire librement pendant 24 h après le dernier message de la personne. */
    public static function fenetre(string $numero): ?\Illuminate\Support\Carbon
    {
        $d = self::where('numero', $numero)->where('sens', 'recu')->max('created_at');
        $fin = $d ? \Illuminate\Support\Carbon::parse($d)->addDay() : null;

        return $fin?->isFuture() ? $fin : null;
    }
}
