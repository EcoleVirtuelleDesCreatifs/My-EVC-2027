<?php

namespace App\Support;

use App\Models\Resource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** La couverture fait le décor : teinte de fond, couleur vive et texte lisible, tirés de l'image du livre. */
class DecorLivre
{
    /** @return array{fond: string, encre: string, vif: string, sombre: bool, ratio: float} */
    public static function pour(Resource $r): array
    {
        $chemin = str_starts_with((string) $r->cover_image, '/storage/') ? substr($r->cover_image, 9) : null;
        if (! $chemin) {
            [$fond, $vif] = $r->cover();

            return self::palette(self::rvb($fond), self::rvb($vif), 1.42);
        }

        return Cache::rememberForever('decor-livre:2:'.$chemin, fn () => rescue(fn () => self::lire((string) Storage::disk('public')->get($chemin)), null, false)
            ?? self::palette([14, 26, 60], [243, 152, 34], 1.42));
    }

    /** Variables CSS posées sur l'élément qui prend la couleur du livre ; l'épaisseur suit le nombre de pages. */
    public static function style(Resource $r): string
    {
        $d = self::pour($r);

        return "--fond:{$d['fond']};--encre:{$d['encre']};--vif:{$d['vif']};--ratio:{$d['ratio']};--ep:".self::epaisseur($r).'px';
    }

    public static function epaisseur(Resource $r): int
    {
        return (int) round(8 + min(500, (int) ($r->pages ?: 120)) * .076);   // 40 pages : 11 px, 484 pages : 45 px
    }

    private static function lire(string $octets): ?array
    {
        $src = @imagecreatefromstring($octets);
        if (! $src) {
            return null;
        }
        $ratio = round(imagesy($src) / imagesx($src), 3);
        $im = imagecreatetruecolor(48, 68);
        imagecopyresampled($im, $src, 0, 0, 0, 0, 48, 68, imagesx($src), imagesy($src));
        $bords = $teintes = [];
        for ($y = 1; $y < 67; $y++) {
            for ($x = 1; $x < 47; $x++) {
                $p = imagecolorat($im, $x, $y);
                $c = [($p >> 16) & 255, ($p >> 8) & 255, $p & 255];
                if ($x < 5 || $x > 42 || $y < 6 || $y > 61) {   // le fond se lit sur les bords, où il n'y a pas de titre
                    self::ajouter($bords, implode('-', array_map(fn ($v) => $v >> 5, $c)), $c, 1);
                }
                $sat = max($c) - min($c);
                if ($sat > 70) {
                    self::ajouter($teintes, (string) (int) (self::teinte($c) / 30), $c, $sat);
                }
            }
        }
        $moyenne = fn (array $lots) => collect($lots)->sortByDesc('poids')->map(fn ($l) => array_map(fn ($s) => (int) round($s / $l['poids']), $l['somme']))->first();

        return self::palette($moyenne($bords), $teintes ? $moyenne($teintes) : [243, 152, 34], $ratio);
    }

    private static function ajouter(array &$lots, string $cle, array $c, int $poids): void
    {
        $lots[$cle] ??= ['poids' => 0, 'somme' => [0, 0, 0]];
        $lots[$cle]['poids'] += $poids;
        foreach ($c as $i => $v) {
            $lots[$cle]['somme'][$i] += $v * $poids;
        }
    }

    private static function palette(array $fond, array $vif, float $ratio): array
    {
        $sombre = self::luminance($fond) < .3;
        // Teinte moyenne : on l'assombrit ou on l'éclaircit pour que le texte reste lisible.
        while ($sombre && self::luminance($fond) > .06) {
            $fond = array_map(fn ($v) => (int) ($v * .92), $fond);
        }
        while (! $sombre && self::luminance($fond) < .68) {
            $fond = array_map(fn ($v) => (int) min(255, $v + 6), $fond);
        }
        $encre = $sombre ? [255, 255, 255] : [14, 26, 60];
        for ($i = 0; $i < 60 && self::contraste($vif, $fond) < ($sombre ? 6.5 : 4.5); $i++) {
            $vif = array_map(fn ($v) => (int) ($sombre ? min(255, (int) ($v * 1.06) + 1) : max(0, $v - 5)), $vif);
        }

        return ['fond' => self::hex($fond), 'encre' => self::hex($encre), 'vif' => self::hex($vif), 'sombre' => $sombre, 'ratio' => $ratio];
    }

    private static function teinte(array $c): float
    {
        [$r, $v, $b] = $c;
        $max = max($c);
        $d = max(1, $max - min($c));
        $h = $max === $r ? fmod(($v - $b) / $d + 6, 6) : ($max === $v ? ($b - $r) / $d + 2 : ($r - $v) / $d + 4);

        return fmod($h * 60 + 15, 360);   // décalé pour garder les rouges ensemble
    }

    public static function contraste(array $a, array $b): float
    {
        [$x, $y] = [self::luminance($a), self::luminance($b)];

        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    private static function luminance(array $c): float
    {
        [$r, $v, $b] = array_map(fn ($x) => ($x /= 255) <= .04045 ? $x / 12.92 : (($x + .055) / 1.055) ** 2.4, $c);

        return .2126 * $r + .7152 * $v + .0722 * $b;
    }

    public static function rvb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private static function hex(array $c): string
    {
        return sprintf('#%02x%02x%02x', ...$c);
    }
}
