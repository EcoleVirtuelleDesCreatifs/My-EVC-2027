<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** Paramètres modifiables dans l'administration : clé => [libellé, valeur par défaut]. */
    public const DEFAULTS = [
        'school_email' => ['E-mail de l\'école', 'info@ecolevirtuelledescreatifs.com'],
        'whatsapp_ci' => ['WhatsApp Côte d\'Ivoire (sans +)', '2250747259507'],
        'whatsapp_fr' => ['WhatsApp France (sans +)', '33605668823'],
        'whatsapp_relances' => ['WhatsApp des relances automatiques (sans +)', '2250717258602'],
        'phone' => ['Téléphone (appels)', '+225 07 17 25 86 02'],
        'address' => ['Adresse', 'Abidjan, Côte d\'Ivoire'],
        'director' => ['Directeur général (signature des documents)', 'Bilé Bossombra'],
        'rccm' => ['Numéro RCCM', ''],
        'convention_responsable' => ['E-convention : signataire de la convention et « Dossier traité par »', 'Amandine Kra'],
        'convention_fonction' => ['E-convention : fonction du signataire', 'Directrice pédagogique'],
        'stage_depuis' => ['E-convention : stage exigé pour les sessions qui se terminent à partir du (AAAA-MM-JJ, vide = tous les étudiants)', ''],
        'penalite_retard' => ['Pénalité de retard de paiement, en FCFA (0 = aucune ; le règlement intérieur publié indique 5 350)', '5350'],
        'penalite_depuis' => ['Pénalité automatique : soldes dont l’échéance tombe à partir du (AAAA-MM-JJ, vide = pas d’application automatique)', ''],
        'ga4_measurement_id' => ['ID de mesure Google Analytics 4 (G-XXXXXXX, vide = désactivé)', ''],
        'meta_pixel_id' => ['ID Meta Pixel (chiffres, vide = désactivé)', ''],
    ];

    public static function get(string $key, ?string $default = null): ?string
    {
        $all = Cache::rememberForever('settings', fn () => static::pluck('value', 'key')->all());

        return $all[$key] ?? $default ?? (self::DEFAULTS[$key][1] ?? null);
    }

    public static function put(string $key, ?string $value): void
    {
        static::updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('settings');
    }
}
