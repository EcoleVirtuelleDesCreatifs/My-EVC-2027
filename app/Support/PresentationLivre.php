<?php

namespace App\Support;

use App\Models\Resource;

/**
 * Découpe la présentation saisie dans l'administration : sous-titre (première ligne « Titre – sous-titre »),
 * texte, et fiche technique (dernier paragraphe « Auteur : … »). Un texte écrit autrement reste entier.
 */
class PresentationLivre
{
    /** @return array{sousTitre: ?string, texte: string, fiche: array<string, string>} */
    public static function lire(Resource $r): array
    {
        $html = TexteRiche::nettoyer($r->presentation(), false);
        $sousTitre = null;
        if (preg_match('#^\s*<(p|h[1-4])[^>]*>(.*?)</\1>#su', $html, $m)) {
            $ligne = self::texte($m[2]);
            $morceaux = preg_split('/\s+[–—-]\s+/u', $ligne, 2);
            if (self::cle($morceaux[0]) === self::cle($r->title) && mb_strlen($ligne) < 220) {
                $sousTitre = $morceaux[1] ?? null;
                $html = substr($html, strlen($m[0]));
            }
        }
        $fiche = [];
        if (preg_match('#<p[^>]*>((?:(?!</p>).)*Auteur\s*:(?:(?!</p>).)*)</p>\s*$#su', $html, $m)) {
            foreach (preg_split('#<br\s*/?>|\n#', $m[1]) as $l) {
                if (preg_match('/^([^:]{2,40}?)\s*:\s*(.+)$/u', self::texte($l), $k)) {
                    $fiche[$k[1]] = $k[2];
                }
            }
            if ($fiche) {
                $html = substr($html, 0, -strlen($m[0]));
            }
        }
        // « Au programme : » saisi en simple paragraphe devient un vrai intertitre, lisible par les moteurs.
        $html = preg_replace('#<p>\s*(?:<(?:strong|b)>)?\s*Au programme\s*:?\s*(?:</(?:strong|b)>)?\s*:?\s*</p>#iu', '<h2>Au programme</h2>', $html);

        return ['sousTitre' => $sousTitre, 'texte' => trim($html), 'fiche' => $fiche];
    }

    private static function texte(string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function cle(string $t): string
    {
        return str($t)->slug('')->value();
    }
}
