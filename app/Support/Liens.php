<?php

namespace App\Support;

/** Liens saisis par les étudiants : « https:// » ajouté si besoin, seules les vraies adresses web sont gardées. */
class Liens
{
    /** Réseaux proposés dans le profil : [nom, icône, domaines acceptés, adresse construite à partir d'un simple pseudo, exemple]. */
    public const RESEAUX = [
        'facebook' => ['Facebook', 'fa-brands fa-facebook', ['facebook.com', 'fb.com', 'fb.me'], 'https://www.facebook.com/%s', 'facebook.com/votre.nom'],
        'linkedin' => ['LinkedIn', 'fa-brands fa-linkedin', ['linkedin.com', 'lnkd.in'], 'https://www.linkedin.com/in/%s', 'linkedin.com/in/votre-nom'],
        'instagram' => ['Instagram', 'fa-brands fa-instagram', ['instagram.com'], 'https://www.instagram.com/%s', 'instagram.com/votrenom'],
        'tiktok' => ['TikTok', 'fa-brands fa-tiktok', ['tiktok.com'], 'https://www.tiktok.com/@%s', 'tiktok.com/@votrenom'],
        'behance' => ['Behance', 'fa-brands fa-behance', ['behance.net', 'be.net'], 'https://www.behance.net/%s', 'behance.net/votrenom'],
        'youtube' => ['YouTube', 'fa-brands fa-youtube', ['youtube.com', 'youtu.be'], 'https://www.youtube.com/@%s', 'youtube.com/@votrechaine'],
        'site' => ['Site web ou portfolio', 'fa-solid fa-globe', [], null, 'votre-site.com'],
    ];

    /** Adresse web complète, ou null si ce n'en est pas une. */
    public static function normaliser(string $saisie): ?string
    {
        $lien = trim($saisie, " \t\n\r\0\x0B,;<>\"");
        if ($lien === '') {
            return null;
        }
        if (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $lien) || preg_match('#^[a-z0-9.-]+\.[a-z]{2,}:\d+#i', $lien)) {
            $lien = 'https://'.ltrim($lien, '/');
        }
        $lien = preg_replace_callback('/[^\x21-\x7E]+/u', fn ($m) => rawurlencode($m[0]), $lien);
        $hote = (string) parse_url($lien, PHP_URL_HOST);

        return preg_match('#^https?://#i', $lien) && filter_var($lien, FILTER_VALIDATE_URL)
            && parse_url($lien, PHP_URL_USER) === null && preg_match('/^([a-z0-9-]+\.)+[a-z][a-z0-9-]*[a-z0-9]$/i', $hote) ? $lien : null;
    }

    /** Sépare une zone de texte en liens valides et en morceaux qui n'en sont pas. @return array{0: string[], 1: string[]} */
    public static function analyser(string $texte): array
    {
        $bons = $mauvais = [];
        foreach (preg_split('/\s+/u', trim($texte), -1, PREG_SPLIT_NO_EMPTY) as $morceau) {
            ($lien = self::normaliser($morceau)) ? $bons[] = $lien : $mauvais[] = $morceau;
        }

        return [array_values(array_unique($bons)), $mauvais];
    }

    /** Lien de profil pour un réseau : accepte l'adresse complète, l'adresse sans https ou le pseudo (« @awa »). */
    public static function profil(string $reseau, string $saisie): ?string
    {
        [, , $domaines, $modele] = self::RESEAUX[$reseau];
        $saisie = trim($saisie);
        if ($modele && preg_match('/^@?[\w.-]{2,60}$/u', $saisie) && ! preg_match('/\.(com|net|me|in|be)$/i', $saisie)) {
            return sprintf($modele, rawurlencode(ltrim($saisie, '@')));
        }
        $lien = self::normaliser($saisie);

        return $lien && (! $domaines || self::reseau($lien) === $reseau) ? $lien : null;
    }

    /** Réseau auquel appartient une adresse, ou null. */
    public static function reseau(string $lien): ?string
    {
        $hote = strtolower((string) parse_url($lien, PHP_URL_HOST));
        foreach (self::RESEAUX as $cle => [, , $domaines]) {
            foreach ($domaines as $d) {
                if ($hote === $d || str_ends_with($hote, '.'.$d)) {
                    return $cle;
                }
            }
        }

        return null;
    }
}
