<?php

namespace App\Support;

/** Textes de la RECO 60 écrits avec l'éditeur : nettoyage, affichage et version sans mise en forme. */
class TexteRiche
{
    public const DOSSIER = 'reco-presentations';

    /**
     * Texte mis en forme débarrassé de tout code, vide s'il ne contient rien.
     * Seules les images envoyées depuis l'éditeur sont admises ; $provisoires accepte aussi celles qui ne sont pas encore rangées.
     */
    public static function nettoyer(?string $html, bool $images = true, bool $provisoires = false): string
    {
        $html = trim((string) $html);
        if ($html !== '' && ! preg_match('/<\/?[a-z][^>]*>/i', $html)) {   // textes saisis avant l'éditeur
            $html = collect(preg_split('/\R\s*\R/u', $html))->map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>')->implode('');
        }
        $html = ProjectBrief::sanitize($html, fn (string $src) => $images && (preg_match('#^/storage/'.self::DOSSIER.'/[\w-]+\.(?:jpe?g|png|webp|gif)$#i', $src)
            || ($provisoires && str_starts_with($src, ProjectBrief::TEMP_IMAGE))) ? $src : null);

        return ProjectBrief::text($html) === '' && ! str_contains($html, '<img') ? '' : $html;
    }

    /** Version sans mise en forme : e-mails, notifications, résumés. */
    public static function texte(?string $html): string
    {
        return ProjectBrief::text(self::nettoyer($html));
    }

    /** Règles de validation ; la longueur se compte sur le texte visible, pas sur les balises. */
    public static function regles(int $max, bool $requis = false, int $min = 0, bool $images = false): array
    {
        return [$requis ? 'required' : 'nullable', 'string', function ($champ, $valeur, $refuser) use ($max, $requis, $min, $images) {
            $html = self::nettoyer($valeur, $images, true);
            $n = mb_strlen(ProjectBrief::text($html));
            if ($requis && $html === '') {
                $refuser('Écrivez un texte avant d\'envoyer.');
            } elseif ($min && $n < $min) {
                $refuser('Écrivez au moins '.$min.' caractères.');
            } elseif ($n > $max || strlen($html) > 60000) {
                $refuser('Ce texte est trop long : '.number_format($max, 0, ',', ' ').' caractères au maximum.');
            }
        }];
    }

    /** Fichiers images cités par un texte. */
    public static function fichiers(?string $html): array
    {
        preg_match_all('#/storage/('.self::DOSSIER.'/[\w-]+\.\w+)#', (string) $html, $m);

        return array_values(array_unique($m[1]));
    }
}
