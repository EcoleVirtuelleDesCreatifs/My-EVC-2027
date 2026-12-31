<?php

namespace App\Support;

/** Prix Meta par message livré, en dollars, selon l'indicatif du destinataire (tarif du 1er octobre 2026). Sert à une estimation. */
class TarifsWhatsapp
{
    private const DOLLAR = 600;   // FCFA, arrondi par prudence

    private const AFRIQUE = ['213', '244', '229', '267', '226', '257', '237', '235', '242', '225', '291', '268', '251', '241', '220', '233', '245', '254', '266', '231', '218', '261', '265', '223', '222', '258', '264', '227', '250', '221', '232', '252', '211', '249', '255', '228', '216', '256', '260', '263'];

    private const AUTRES = ['212' => [0.0414, 0.0230], '971' => [0.0576, 0.0157], '33' => [0.0859, 0.0300], '32' => [0.0592, 0.0171], '91' => [0.0118, 0.0014], '1' => [0.0250, 0.0034]];

    public static function dollars(string $numero, string $categorie): float
    {
        $i = $categorie === 'MARKETING' ? 0 : 1;
        if (in_array(substr($numero, 0, 3), self::AFRIQUE, true)) {
            return [0.0225, 0.0040][$i];
        }
        foreach (self::AUTRES as $p => $prix) {
            if (str_starts_with($numero, (string) $p)) {
                return $prix[$i];
            }
        }

        return [0.0604, 0.0077][$i];
    }

    /** Coût estimé en FCFA. @param iterable<string> $numeros */
    public static function fcfa(iterable $numeros, string $categorie): int
    {
        return (int) ceil(collect($numeros)->sum(fn ($n) => self::dollars((string) $n, $categorie)) * self::DOLLAR);
    }
}
