<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Images du site public : variantes WebP (srcset) générées par `php artisan site:images`,
 * et réécriture des balises <img> pour déclarer dimensions, WebP et versions mobiles.
 */
class ResponsiveImages
{
    public const SOURCE = 'assets/site/img';

    public const OUTPUT = 'assets/site/img/opt';

    /** Images envoyées depuis l'administration (disque « public », servi sous /storage). */
    public const STORAGE_OUTPUT = 'opt';

    public const WIDTHS = [480, 960, 1440];

    private static ?array $manifest = null;

    public static function manifestPath(): string
    {
        return public_path(self::OUTPUT.'/manifest.json');
    }

    public static function manifest(): array
    {
        if (self::$manifest === null) {
            $file = self::manifestPath();
            self::$manifest = (is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : []) + self::storageManifest();
        }

        return self::$manifest;
    }

    private static function storageManifest(): array
    {
        $disk = Storage::disk('public');
        $file = self::STORAGE_OUTPUT.'/manifest.json';

        return $disk->exists($file) ? (json_decode((string) $disk->get($file), true) ?: []) : [];
    }

    /**
     * Génère les variantes WebP des images envoyées (« /storage/… »), une seule fois par fichier.
     *
     * @return int nombre d'images ajoutées
     */
    public static function optimiserEnvois(iterable $urls, int $quality = 78): int
    {
        $disk = Storage::disk('public');
        $manifest = self::storageManifest();
        $added = 0;
        foreach ($urls as $url) {
            $url = '/'.ltrim((string) parse_url(html_entity_decode((string) $url), PHP_URL_PATH), '/');
            $relative = Str::after($url, '/storage/');
            if (! str_starts_with($url, '/storage/') || str_contains($url, '..') || isset($manifest[$url]) || ! $disk->exists($relative)) {
                continue;
            }
            $path = $disk->path($relative);
            [$width, $height, $type] = @getimagesize($path) ?: [0, 0, 0];
            // Au-delà de 40 mégapixels, la conversion demanderait trop de mémoire à l'hébergement.
            if (! $width || ! $height || $width * $height > 40_000_000 || ! in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                continue;
            }
            $image = self::load($path);
            [$width, $height] = [imagesx($image), imagesy($image)];
            $base = self::STORAGE_OUTPUT.'/'.Str::slug(Str::limit(pathinfo($relative, PATHINFO_FILENAME), 60, '')).'-'.substr(md5($url), 0, 8);
            $widths = array_values(array_unique([...array_filter(self::WIDTHS, fn ($w) => $w < $width * 0.9), min($width, max(self::WIDTHS))]));
            $variants = [];
            foreach ($widths as $w) {
                $scaled = $w === $width ? $image : imagescale($image, $w, (int) round($height * $w / $width), IMG_BICUBIC);
                imagepalettetotruecolor($scaled);
                imagealphablending($scaled, false);
                imagesavealpha($scaled, true);
                ob_start();
                imagewebp($scaled, null, $quality);
                $disk->put($base.'-'.$w.'.webp', ob_get_clean());
                $variants[$w] = '/storage/'.$base.'-'.$w.'.webp';
            }
            unset($image, $scaled);
            $manifest[$url] = ['width' => $width, 'height' => $height, 'variants' => $variants];
            $added++;
            // Enregistré au fil de l'eau : une interruption ne fait pas perdre le travail déjà fait.
            $disk->put(self::STORAGE_OUTPUT.'/manifest.json', json_encode($manifest, JSON_UNESCAPED_SLASHES));
        }
        self::flush();

        return $added;
    }

    public static function flush(): void
    {
        self::$manifest = null;
    }

    /** Entrée du manifeste pour un chemin public (« /assets/site/img/x.jpg »), ou null. */
    public static function find(string $src): ?array
    {
        $path = '/'.ltrim((string) parse_url(html_entity_decode($src), PHP_URL_PATH), '/');

        return self::manifest()[$path] ?? null;
    }

    public static function rewrite(string $html): string
    {
        if (! self::manifest()) {
            return $html;
        }

        $html = preg_replace_callback('/<img\b[^>]*>/i', function (array $m) {
            $tag = $m[0];
            if (! preg_match('/\ssrc="([^"]+)"/i', $tag, $src) || ! ($image = self::find($src[1]))) {
                return $tag;
            }
            $add = [];
            if (! empty($image['variants'])) {
                $variants = $image['variants'];
                $tag = str_replace($src[0], ' src="'.end($variants).'"', $tag);
                if (! preg_match('/\ssrcset=/i', $tag)) {
                    $add[] = 'srcset="'.collect($variants)->map(fn ($url, $w) => $url.' '.$w.'w')->implode(', ').'"';
                    if (! preg_match('/\ssizes=/i', $tag)) {
                        $add[] = 'sizes="'.(str_contains($src[1], '/logo') ? '240px' : '100vw').'"';
                    }
                }
            }
            if (! preg_match('/\swidth=/i', $tag) && ! preg_match('/\sheight=/i', $tag)) {
                $add[] = 'width="'.$image['width'].'" height="'.$image['height'].'"';
            }

            return $add ? preg_replace('/\s*\/?>$/', ' '.implode(' ', $add).'>', $tag) : $tag;
        }, $html) ?? $html;

        // Vignettes posées en fond (photos du jury, lauréats) : la plus petite variante suffit.
        return preg_replace_callback('#(style="[^"]*url\(\'?)(/assets/site/img/[^)\'"]+)#i', function (array $m) {
            $variants = self::find($m[2])['variants'] ?? [];

            return $m[1].($variants ? reset($variants) : $m[2]);
        }, $html) ?? $html;
    }

    /**
     * Génère les variantes WebP de chaque image JPEG/PNG et enregistre les dimensions (SVG compris).
     *
     * @return array{images:int, generated:int, before:int, after:int}
     */
    public static function build(int $quality = 78, bool $force = false): array
    {
        $sourceDir = public_path(self::SOURCE);
        $outputDir = public_path(self::OUTPUT);
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }
        $manifest = [];
        $stats = ['images' => 0, 'generated' => 0, 'before' => 0, 'after' => 0];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($sourceDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            $path = $file->getPathname();
            if (str_starts_with($path, $outputDir) || ! preg_match('/\.(jpe?g|png|svg)$/i', $path)) {
                continue;
            }
            $public = '/'.self::SOURCE.'/'.str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($sourceDir) + 1));
            if (strtolower($file->getExtension()) === 'svg') {
                if ($size = self::svgSize($path)) {
                    $manifest[$public] = $size;
                }

                continue;
            }
            [$width, $height] = getimagesize($path) ?: [0, 0];
            if (! $width || ! $height) {
                continue;
            }
            if (in_array(self::orientation($path), [6, 8], true)) {
                [$width, $height] = [$height, $width];
            }
            $stats['images']++;
            $stats['before'] += filesize($path);
            $base = preg_replace('/\.[^.]+$/', '', str_replace('/', '--', substr($public, strlen('/'.self::SOURCE.'/'))));
            $widths = array_values(array_unique(array_merge(array_filter(self::WIDTHS, fn ($w) => $w < $width * 0.9), [min($width, max(self::WIDTHS))])));
            sort($widths);
            $variants = [];
            $image = null;
            foreach ($widths as $w) {
                $name = $base.'-'.$w.'.webp';
                $target = $outputDir.'/'.$name;
                if ($force || ! is_file($target) || filemtime($target) < filemtime($path)) {
                    $image ??= self::load($path);
                    $scaled = $w === $width ? $image : imagescale($image, $w, (int) round($height * $w / $width), IMG_BICUBIC);
                    imagepalettetotruecolor($scaled);
                    imagealphablending($scaled, false);
                    imagesavealpha($scaled, true);
                    imagewebp($scaled, $target, $quality);
                    if ($scaled !== $image) {
                        imagedestroy($scaled);
                    }
                    $stats['generated']++;
                }
                $variants[$w] = '/'.self::OUTPUT.'/'.$name.'?v='.filemtime($target);
            }
            $stats['after'] += filesize($outputDir.'/'.$base.'-'.end($widths).'.webp');
            if ($image) {
                imagedestroy($image);
            }
            $manifest[$public] = ['width' => $width, 'height' => $height, 'variants' => $variants];
        }
        ksort($manifest);
        file_put_contents(self::manifestPath(), json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        self::flush();

        return $stats;
    }

    private static function load(string $path): \GdImage
    {
        // Certains fichiers portent une extension ne correspondant pas à leur contenu réel.
        $mime = @mime_content_type($path) ?: '';
        $image = match (true) {
            str_contains($mime, 'png') => imagecreatefrompng($path),
            str_contains($mime, 'jpeg'), str_contains($mime, 'jpg') => imagecreatefromjpeg($path),
            default => imagecreatefromstring((string) file_get_contents($path)),
        };

        return match (self::orientation($path)) {
            3 => imagerotate($image, 180, 0), 6 => imagerotate($image, -90, 0), 8 => imagerotate($image, 90, 0), default => $image,
        };
    }

    private static function orientation(string $path): int
    {
        return preg_match('/\.jpe?g$/i', $path) && function_exists('exif_read_data') && ($exif = @exif_read_data($path)) ? (int) ($exif['Orientation'] ?? 1) : 1;
    }

    private static function svgSize(string $path): ?array
    {
        $svg = (string) file_get_contents($path, false, null, 0, 4096);
        if (preg_match('/<svg\b[^>]*>/i', $svg, $root) && preg_match('/\swidth="([\d.]+)(?:px)?"/i', $root[0], $w) && preg_match('/\sheight="([\d.]+)(?:px)?"/i', $root[0], $h)) {
            return ['width' => (int) round($w[1]), 'height' => (int) round($h[1])];
        }
        if (preg_match('/\sviewBox="[\d.\-]+[\s,]+[\d.\-]+[\s,]+([\d.]+)[\s,]+([\d.]+)"/i', $svg, $m)) {
            return ['width' => (int) round($m[1]), 'height' => (int) round($m[2])];
        }

        return null;
    }
}
