<?php

namespace App\Support;

class Whatsapp
{
    /** Lien wa.me ; un numéro local reçoit l'indicatif du pays (Côte d'Ivoire par défaut). Null si le numéro est inutilisable. */
    public static function lien(?string $telephone, ?string $pays = null, string $texte = ''): ?string
    {
        $brut = trim((string) $telephone);
        $n = preg_replace('/\D/', '', $brut);
        if (str_starts_with($n, '00')) {
            $n = substr($n, 2);
        } elseif (! str_starts_with($brut, '+') && strlen($n) === 10 && str_starts_with($n, '0')) {
            $n = str_contains(mb_strtolower((string) $pays), 'france') ? '33'.substr($n, 1) : '225'.$n;
        }

        return strlen($n) >= 10 ? 'https://wa.me/'.$n.($texte !== '' ? '?text='.rawurlencode($texte) : '') : null;
    }
}
