<?php

namespace App\Services\Radar;

use App\Models\Setting;

/** Réglages du Radar Job, modifiables dans l'administration. Sans réglage enregistré, le radar suit les valeurs ci-dessous. */
class Reglages
{
    private const CLE = 'radar_reglages';

    private const DEFAUT = [
        'note_min' => 50, 'minutes_ci' => 30, 'heures_monde' => 2, 'alertes' => true,
        'zones' => ['ci', 'afrique', 'anglophone', 'teletravail', 'freelance', 'monde'],
        'contrats' => [],      // vide : tous
        'exclus' => [],        // mots qui écartent une annonce quand ils sont dans son titre
        'metiers' => [],       // clé => [nom, actif, mots[], competences[], formation]
        'sites' => [],         // clé => [nom, zone, url, type rss|page|lien]
    ];

    public static function tout(): array
    {
        // Gardés le temps d'un passage : le radar relit ces réglages pour chaque annonce
        if (! app()->bound(self::CLE)) {
            $r = json_decode((string) Setting::get(self::CLE, ''), true);
            app()->instance(self::CLE, array_merge(self::DEFAUT, is_array($r) ? array_intersect_key($r, self::DEFAUT) : []));
        }

        return app(self::CLE);
    }

    public static function get(string $cle): mixed
    {
        return self::tout()[$cle];
    }

    public static function enregistrer(array $valeurs): void
    {
        Setting::put(self::CLE, json_encode(array_intersect_key($valeurs, self::DEFAUT) + self::tout(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        app()->forgetInstance(self::CLE);
    }

    /**
     * Métiers suivis : les trois de l'école, complétés par les mots ajoutés, puis ceux créés dans les réglages.
     *
     * @return array<string, array{nom:string, actif:bool, mots:array, competences:array, formation:?string, metier:string, outils:string, voisin:?string, base:bool}>
     */
    public static function metiers(bool $tous = false): array
    {
        $ajouts = self::get('metiers');
        $r = [];
        foreach (Analyste::FAMILLES as $code => $nom) {
            $a = $ajouts[$code] ?? [];
            [$metier, $outils, $voisin] = Analyste::METIERS[$code];
            $r[$code] = ['nom' => $nom, 'actif' => $a['actif'] ?? true, 'mots' => $a['mots'] ?? [], 'competences' => $a['competences'] ?? [], 'formation' => $code, 'base' => true,
                'metier' => self::ajouter($metier, $a['mots'] ?? []), 'outils' => self::ajouter($outils, $a['competences'] ?? []), 'voisin' => $voisin];
        }
        foreach (array_diff_key($ajouts, Analyste::FAMILLES) as $cle => $a) {
            $r[$cle] = ['nom' => $a['nom'], 'actif' => $a['actif'] ?? true, 'mots' => $a['mots'], 'competences' => $a['competences'] ?? [], 'formation' => $a['formation'] ?? null, 'base' => false,
                'metier' => self::motif($a['mots']), 'outils' => self::motif($a['competences'] ?? []), 'voisin' => null];
        }

        return $tous ? $r : array_filter($r, fn ($m) => $m['actif']);
    }

    /** @return array<string, string> */
    public static function noms(): array
    {
        return array_map(fn ($m) => $m['nom'], self::metiers());
    }

    private static function ajouter(string $motif, array $mots): string
    {
        return $mots ? '/'.substr($motif, 1, strrpos($motif, '/') - 1).'|'.substr(self::motif($mots), 1, -3).'/iu' : $motif;
    }

    /** Mots saisis vers une recherche tolérante : accents, féminin, pluriel et espaces. Sans mot, rien ne correspond. */
    public static function motif(array $mots): string
    {
        $mots = array_filter(array_map('trim', $mots), fn ($m) => $m !== '');
        if (! $mots) {
            return '/(?!)/iu';
        }
        $sans = ['a' => '[aàâä]', 'c' => '[cç]', 'e' => '[eéèêë]', 'i' => '[iîï]', 'o' => '[oôö]', 'u' => '[uùûü]', ' ' => '(?:s|es?|x)?\s+'];
        $x = array_map(fn ($m) => strtr(preg_quote(preg_replace('/\s+/', ' ', \Illuminate\Support\Str::ascii(mb_strtolower($m))), '/'), $sans), $mots);

        return '/(?<!\p{L})(?:'.implode('|', $x).')(?:s|es?|\(e\)|·e)?(?!\p{L})/iu';
    }

    /** Sites lus automatiquement : ceux du radar et ceux ajoutés dans les réglages. Même forme que Lecteur::SOURCES. */
    public static function sources(): array
    {
        $r = Lecteur::SOURCES;
        foreach (self::get('sites') as $cle => $s) {
            if ($s['type'] !== 'lien') {
                $r[$cle] = [$s['nom'], Lecteur::ZONES[$s['zone']] ?? '', $s['url'], $s['type'] === 'rss' ? 'rss' : 'page', $s['type'], $s['zone']];
            }
        }

        return $r;
    }
}
