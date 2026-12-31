<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Pays écrit à la main (« ivoirien », « COTE D IVOIRE », « Abidjan ») ramené à un nom unique. Null si on ne reconnaît rien. */
class Pays
{
    private const INDICES = ['Côte d’Ivoire' => 'ivoir|cote d|abidjan|marcory|koumassi|yopougon|palmeraie|^ci$', 'Burkina Faso' => 'burkin|ouaga|^reo$|bobo', 'Guinée équatoriale' => 'equatorial', 'Guinée-Bissau' => 'bissau', 'Guinée' => 'guine|conakry',
        'Mali' => '^mali|bamako', 'Sénégal' => 'senegal|dakar', 'Togo' => 'togo|lome', 'Bénin' => 'benin|cotonou', 'Nigéria' => 'nigeria\b|nigerian', 'Niger' => '^niger', 'Cameroun' => 'camerou', 'Gabon' => 'gabon', 'Tchad' => 'tchad',
        'RD Congo' => 'rd ?c|republique democratique|kinshasa', 'Congo' => 'congo', 'Centrafrique' => 'centrafri', 'Madagascar' => 'madagas|malgache', 'Comores' => 'comor', 'Mauritanie' => 'mauritan', 'Maroc' => 'maroc|marrakech|casablanca', 'Algérie' => 'algeri', 'Tunisie' => 'tunis',
        'Haïti' => 'haiti', 'France' => 'franc|paris', 'Belgique' => 'belg', 'Suisse' => 'suisse', 'Canada' => 'canad|quebec|montreal', 'Ghana' => 'ghan', 'Émirats arabes unis' => 'emirat|dubai|abou dhabi', 'Inde' => '^inde\b|^indien', 'États-Unis' => '^usa?$|etats.?unis|americain|indiana'];

    public static function nom(?string $x): ?string
    {
        $s = trim(preg_replace('/[^a-z]+/', ' ', Str::lower(Str::ascii((string) $x))));
        if ($s === '') {
            return null;
        }
        // Plusieurs pays dans la même réponse : le premier cité.
        $trouve = null;
        $rang = PHP_INT_MAX;
        foreach (self::INDICES as $pays => $re) {
            if (preg_match('/'.$re.'/', $s, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $rang) {
                [$trouve, $rang] = [$pays, $m[0][1]];
            }
        }

        return $trouve;
    }
}
