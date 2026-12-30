<?php

namespace App\Support;

use App\Models\Resource;
use Illuminate\Support\Facades\Storage;

/** Image de partage d'un livre (1200 × 630, JPEG) : couverture et titre sur fond EVC, au format attendu par les réseaux. */
class ApercuLivre
{
    /** Change avec le titre ou la couverture : les réseaux gardent longtemps une image à la même adresse. */
    public static function cle(Resource $r): string
    {
        return hash('crc32b', $r->title.'|'.$r->cover_image.'|1');
    }

    public static function fichier(Resource $r): string
    {
        $disque = Storage::disk('local');
        $path = 'apercus-livres/'.$r->id.'-'.self::cle($r).'.jpg';
        if (! $disque->exists($path)) {
            $disque->put($path, self::dessiner($r));
        }

        return $disque->path($path);
    }

    private static function dessiner(Resource $r): string
    {
        $im = imagecreatetruecolor(1200, 630);
        $c = fn (string $hex) => imagecolorallocate($im, ...array_map('hexdec', str_split(ltrim($hex, '#'), 2)));
        imagefilledrectangle($im, 0, 0, 1200, 630, $c('#0E1A3C'));
        imagefilledrectangle($im, 0, 0, 14, 630, $c('#F39822'));

        // Couverture : l'image du livre, sinon un aplat aux couleurs de son rayon
        [$x, $y, $w, $h] = [90, 60, 340, 510];
        imagefilledrectangle($im, $x + 12, $y + 12, $x + $w + 12, $y + $h + 12, $c('#081026'));
        $disque = Storage::disk('public');
        $image = str_starts_with((string) $r->cover_image, '/storage/') ? substr($r->cover_image, 9) : null;
        $src = $image && $disque->exists($image) ? @imagecreatefromstring((string) $disque->get($image)) : false;
        if ($src) {
            [$sw, $sh] = [imagesx($src), imagesy($src)];
            $k = max($w / $sw, $h / $sh);
            [$cw, $ch] = [(int) round($w / $k), (int) round($h / $k)];
            imagecopyresampled($im, $src, $x, $y, intdiv($sw - $cw, 2), intdiv($sh - $ch, 2), $w, $h, $cw, $ch);
        } else {
            [$fond, $accent] = $r->cover();
            imagefilledrectangle($im, $x, $y, $x + $w, $y + $h, $c($fond));
            imagefilledrectangle($im, $x + 26, $y + 40, $x + 96, $y + 46, $c($accent));
            self::texte($im, $r->coverTitle(), 25, $x + 26, $y + 105, $w - 52, 8, $c($accent));
        }

        $orange = $c('#F39822');
        self::texte($im, 'LIVRE NUMÉRIQUE', 19, 500, 130, 620, 1, $orange);
        $bas = self::texte($im, $r->title, mb_strlen($r->title) > 60 ? 36 : 46, 500, 205, 620, 5, $c('#FFFFFF'));
        self::texte($im, 'École Virtuelle des Créatifs', 21, 500, max(540, $bas + 40), 620, 1, $c('#C7CFEA'));

        ob_start();
        imagejpeg($im, null, 86);

        return (string) ob_get_clean();
    }

    /** Texte coupé entre les mots, sur $max lignes au plus ; renvoie la position après la dernière ligne. */
    private static function texte(\GdImage $im, string $texte, int $taille, int $x, int $y, int $largeur, int $max, int $couleur): int
    {
        $police = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        if (! function_exists('imagettftext') || ! is_file($police)) {
            return $y;   // hébergement sans FreeType : couverture seule
        }
        $mesure = fn (string $t) => ($b = imagettfbbox($taille, 0, $police, $t))[2] - $b[0];
        $lignes = [''];
        foreach (preg_split('/\s+/u', trim($texte)) as $mot) {
            $essai = ltrim(end($lignes).' '.$mot);
            if (end($lignes) !== '' && $mesure($essai) > $largeur) {
                $lignes[] = $mot;
            } else {
                $lignes[array_key_last($lignes)] = $essai;
            }
        }
        if (count($lignes) > $max) {
            $lignes = array_slice($lignes, 0, $max);
            $lignes[$max - 1] .= '…';
        }
        foreach ($lignes as $l) {
            while ($mesure($l) > $largeur && mb_strlen($l) > 2) {
                $l = mb_substr($l, 0, -2).'…';
            }
            imagettftext($im, $taille, 0, $x, $y, $couleur, $police, $l);
            $y += (int) round($taille * 1.55);
        }

        return $y;
    }
}
