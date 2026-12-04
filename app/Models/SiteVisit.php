<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteVisit extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['visitor', 'country_code', 'country', 'city', 'path', 'referrer_host', 'channel', 'source', 'device', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** Visiteurs distincts actifs récemment (« en ligne »). */
    public static function enLigne(int $minutes = 15): \Illuminate\Support\Collection
    {
        return static::where('created_at', '>=', now()->subMinutes($minutes))
            ->select('visitor', 'country_code', 'country', 'city', 'path', 'created_at')
            ->latest('created_at')->get()
            ->unique('visitor')->values();
    }

    /** Drapeau emoji depuis le code pays ISO-3166 alpha-2. */
    public static function drapeau(?string $code): string
    {
        if (! $code || strlen($code) !== 2) {
            return '🌍';
        }
        $code = strtoupper($code);

        return mb_chr(0x1F1E6 + ord($code[0]) - 65).mb_chr(0x1F1E6 + ord($code[1]) - 65);
    }
}
