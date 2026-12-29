<?php

namespace App\Support;

use RuntimeException;

/**
 * Remplit les champs d'un formulaire PDF sans bibliothèque externe, par mise à jour incrémentale :
 * le document d'origine n'est pas modifié, les champs restent éditables dans un lecteur PDF.
 *
 * Le modèle doit avoir une table xref classique et des objets lisibles :
 *   qpdf --object-streams=disable source.pdf resources/documents/convention-de-stage-evc.pdf
 */
class FormulairePdf
{
    /** Largeurs Helvetica (millièmes de cadratin), caractères 32 à 126. */
    private const W = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556,
        1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556,
        333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    private const COULEUR = '.1176 .1059 .2941 rg';

    /**
     * @param array<string, string|bool|array|null> $valeurs nom du champ => texte, true pour cocher une case, ou images à dessiner : [[fichier PNG, x, y, largeur en points], …]
     * @param list<string> $verrouilles champs en lecture seule dans le PDF
     */
    public static function remplir(string $modele, array $valeurs, array $verrouilles = []): string
    {
        $pdf = file_get_contents($modele);
        if ($pdf === false || ! preg_match('/trailer <<(.*?)>>\s*startxref\s+(\d+)\s+%%EOF\s*$/s', $pdf, $fin) || ! preg_match('/\/Size (\d+)/', $fin[1], $size)) {
            throw new RuntimeException('Modèle PDF illisible.');
        }
        $next = (int) $size[1];
        $objets = [];
        $police = $next++;
        $objets[$police] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        preg_match_all('/^(\d+) 0 obj\n(<<.*\/Subtype \/Widget.*>>)\nendobj/m', $pdf, $champs, PREG_SET_ORDER);
        foreach ($champs as [, $id, $dict]) {
            if (! preg_match('/ \/T \((\w+)\)/', $dict, $t) || ! preg_match('/\/Rect \[ ([\d.]+) ([\d.]+) ([\d.]+) ([\d.]+) \]/', $dict, $r)) {
                continue;
            }
            if ($verrou = in_array($t[1], $verrouilles, true)) {
                $dict = preg_replace_callback('/\/Ff (\d+)/', fn ($m) => '/Ff '.((int) $m[1] | 1), $dict);
            }
            $v = $valeurs[$t[1]] ?? null;
            if ($v === null || $v === '' || $v === false) {
                if ($verrou) {
                    $objets[(int) $id] = $dict;
                }
                continue;
            }
            if (str_contains($dict, '/FT /Btn')) {
                $objets[(int) $id] = str_replace(['/AS /Off', '/V /Off'], ['/AS /Yes', '/V /Yes'], $dict);

                continue;
            }
            [$w, $h] = [$r[3] - $r[1], $r[4] - $r[2]];
            if (is_array($v)) {
                $dessin = $noms = '';
                foreach ($v as $i => [$png, $x, $y, $large]) {
                    [$objets[$next], $objets[$next + 1], $ratio] = self::image($png, $next + 1);
                    $noms .= "/Im$i $next 0 R ";
                    $dessin .= sprintf("q %.2F 0 0 %.2F %.2F %.2F cm /Im%d Do Q\n", $large, $large * $ratio, $x, $y, $i);
                    $next += 2;
                }
                $ap = $next++;
                $objets[$ap] = sprintf("<< /Type /XObject /Subtype /Form /BBox [ 0 0 %.2F %.2F ] /Resources << /XObject << %s>> >> /Length %d >>\nstream\n%s\nendstream", $w, $h, $noms, strlen($dessin), $dessin);
                $objets[(int) $id] = preg_replace('/\/AP << \/N \d+ 0 R >>/', '/AP << /N '.$ap.' 0 R >>', $dict);

                continue;
            }
            $texte = trim(str_replace(["\r\n", "\r"], "\n", (string) $v));
            $flux = self::apparence($texte, $w, $h, (bool) preg_match('/\/Ff 4096\b/', $dict));
            $ap = $next++;
            $objets[$ap] = sprintf("<< /Type /XObject /Subtype /Form /BBox [ 0 0 %.2F %.2F ] /Resources << /Font << /Helv %d 0 R >> >> /Length %d >>\nstream\n%s\nendstream", $w, $h, $police, strlen($flux), $flux);
            $objets[(int) $id] = preg_replace('/\/AP << \/N \d+ 0 R >>/', '/AP << /N '.$ap.' 0 R >>',
                str_replace('/V ()', '/V <FEFF'.strtoupper(bin2hex(mb_convert_encoding($texte, 'UTF-16BE', 'UTF-8'))).'>', $dict));
        }

        // Ajout des objets modifiés, de leur table et d'un nouveau trailer chaîné au premier
        $pdf = rtrim($pdf)."\n";
        ksort($objets);
        $table = '';
        foreach ($objets as $id => $corps) {
            $table .= $id." 1\n".sprintf('%010d', strlen($pdf))." 00000 n \n";
            $pdf .= $id." 0 obj\n".$corps."\nendobj\n";
        }
        $xref = strlen($pdf);
        $trailer = preg_replace('/\/Size \d+/', '/Size '.$next, trim($fin[1]));

        return $pdf."xref\n".$table.'trailer << '.$trailer.' /Prev '.$fin[2]." >>\nstartxref\n".$xref."\n%%EOF\n";
    }

    /** PNG transparent en objets PDF : [image, masque de transparence, hauteur / largeur]. */
    private static function image(string $png, int $masque): array
    {
        $src = imagecreatefrompng($png);
        [$l, $h] = [500, (int) round(500 * imagesy($src) / imagesx($src))];
        $im = imagecreatetruecolor($l, $h);
        imagealphablending($im, false);
        imagecopyresampled($im, $src, 0, 0, 0, 0, $l, $h, imagesx($src), imagesy($src));
        $rvb = $alpha = '';
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $l; $x++) {
                $c = imagecolorat($im, $x, $y);
                $rvb .= chr($c >> 16 & 255).chr($c >> 8 & 255).chr($c & 255);
                $alpha .= chr((int) round((127 - ($c >> 24 & 127)) * 255 / 127));
            }
        }
        $objet = fn (string $data, string $plus) => sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /BitsPerComponent 8 /Filter /FlateDecode %s /Length %d >>\nstream\n%s\nendstream",
            $l, $h, $plus, strlen($z = gzcompress($data, 9)), $z);

        return [$objet($rvb, '/ColorSpace /DeviceRGB /SMask '.$masque.' 0 R'), $objet($alpha, '/ColorSpace /DeviceGray'), $h / $l];
    }

    /** Dessin du texte dans le champ : taille réduite si besoin pour que tout tienne. */
    private static function apparence(string $texte, float $w, float $h, bool $multi): string
    {
        $utile = $w - 4;
        if ($multi) {
            for ($t = 9.0; $t > 6; $t -= .5) {
                if (count($lignes = self::lignes($texte, $t, $utile)) * $t * 1.18 <= $h - 3) {
                    break;
                }
            }
            $lignes = self::lignes($texte, $t, $utile);
            $y = $h - $t - 1;
        } else {
            $texte = str_replace("\n", ' ', $texte);
            $t = max(5.5, min(9.5, 9.5 * $utile / max(1, self::largeur($texte, 9.5))));
            $lignes = [$texte];
            $y = ($h - $t) / 2 + 1;
        }
        $out = sprintf("/Tx BMC\nq\n0 0 %.2F %.2F re W n\nBT\n/Helv %.2F Tf %s\n%.2F TL\n2 %.2F Td\n", $w, $h, $t, self::COULEUR, $t * 1.18, $y);
        foreach ($lignes as $i => $l) {
            $out .= ($i ? 'T* ' : '').'('.addcslashes(self::ansi($l), '()\\').") Tj\n";
        }

        return $out."ET\nQ\nEMC";
    }

    /** @return list<string> */
    private static function lignes(string $texte, float $taille, float $max): array
    {
        $out = [];
        foreach (explode("\n", $texte) as $para) {
            $ligne = '';
            foreach (explode(' ', $para) as $mot) {
                $essai = $ligne === '' ? $mot : $ligne.' '.$mot;
                if ($ligne !== '' && self::largeur($essai, $taille) > $max) {
                    $out[] = $ligne;
                    $essai = $mot;
                }
                $ligne = $essai;
            }
            $out[] = $ligne;
        }

        return $out;
    }

    private static function largeur(string $texte, float $taille): float
    {
        $somme = 0;
        foreach (str_split(\Illuminate\Support\Str::ascii($texte) ?: ' ') as $c) {
            $somme += self::W[ord($c) - 32] ?? 556;
        }

        return $somme * $taille / 1000;
    }

    private static function ansi(string $texte): string
    {
        $avant = mb_substitute_character();
        mb_substitute_character(63);
        $out = mb_convert_encoding(strtr($texte, ["\u{202F}" => ' ', "\u{2009}" => ' ']), 'Windows-1252', 'UTF-8');
        mb_substitute_character($avant);

        return $out;
    }
}
