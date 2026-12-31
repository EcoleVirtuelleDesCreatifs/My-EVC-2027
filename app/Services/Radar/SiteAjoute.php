<?php

namespace App\Services\Radar;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Sites ajoutés par l'administration : contrôle de l'adresse, des règles du site (robots.txt), puis essai de lecture. */
class SiteAjoute
{
    private const AGENT = 'RadarJobEVC/1.0 (+https://www.ecolevirtuelledescreatifs.com)';

    /**
     * Essaie de lire le site comme le fera le radar.
     *
     * @return array{type:string, url:string, message:string, lues:int, utiles:int, exemples:array<int,string>}
     */
    public function examiner(string $url, string $zone): array
    {
        $lien = fn (string $m) => ['type' => 'lien', 'url' => $url, 'message' => $m, 'lues' => 0, 'utiles' => 0, 'exemples' => []];
        if (! $this->publique($url)) {
            return ['type' => 'refus'] + $lien('Cette adresse n’est pas un site public en https.');
        }
        if (! $this->autorise($url)) {
            return $lien('Ce site n’autorise pas la lecture automatique de cette page.');
        }
        $rep = $this->lire($url);
        if (! $rep?->successful()) {
            return $lien($rep ? 'Le site refuse la lecture automatique ou la page n’existe pas (code '.$rep->status().').' : 'Le site ne répond pas pour le moment.');
        }
        $corps = $rep->body();
        $essais = [];
        if (preg_match('/<rss|<item[ >]/i', substr($corps, 0, 4000).'')) {
            $essais[] = ['rss', $url, Lecteur::brut('rss', $url, $corps, $zone)];
        } else {
            $essais[] = ['page', $url, Lecteur::brut('page', $url, $corps, $zone)];
            if (($flux = $this->flux($corps, $url)) && $this->publique($flux) && $this->autorise($flux) && ($f = $this->lire($flux))?->successful()) {
                $essais[] = ['rss', $flux, Lecteur::brut('rss', $flux, $f->body(), $zone)];
            }
        }
        $essais = array_map(function ($e) {
            $utiles = array_values(array_filter($e[2], fn ($o) => Analyste::analyser($o)['score'] > 0));

            return ['type' => $e[0], 'url' => $e[1], 'lues' => count($e[2]), 'utiles' => count($utiles), 'exemples' => array_slice(array_column($utiles ?: $e[2], 'title'), 0, 5)];
        }, $essais);
        usort($essais, fn ($a, $b) => [$b['utiles'], $b['lues']] <=> [$a['utiles'], $a['lues']]);
        if (! $essais[0]['lues']) {
            return $lien('La page s’ouvre, mais aucune annonce n’y est lisible sans navigateur.');
        }

        return $essais[0] + ['message' => $essais[0]['utiles'] ? 'Le radar sait lire ce site.' : 'Le radar lit cette page, mais n’y trouve aucune offre de vos métiers pour l’instant. Vérifiez que ces titres sont bien des offres d’emploi.'];
    }

    /** Lecture sans jamais quitter les adresses publiques, redirections comprises. */
    public function lire(string $url): ?Response
    {
        for ($i = 0; $i < 4; $i++) {
            if (! $this->publique($url)) {
                return null;
            }
            $r = rescue(fn () => Http::withUserAgent(self::AGENT)->withHeaders(['Accept-Language' => 'fr'])->withoutRedirecting()->timeout(20)->connectTimeout(8)->get($url), null, false);
            if (! $r || ! in_array($r->status(), [301, 302, 303, 307, 308], true)) {
                return $r;
            }
            $url = Lecteur::adresse((string) $r->header('Location'), $url);
        }

        return null;
    }

    /** https, sans identifiants ni port particulier, et toutes les adresses IP du domaine sont publiques. */
    public function publique(string $url): bool
    {
        $u = parse_url($url);
        $hote = strtolower($u['host'] ?? '');
        if (($u['scheme'] ?? '') !== 'https' || isset($u['user']) || isset($u['port']) || ! preg_match('/^(?:[a-z0-9-]+\.)+[a-z]{2,}$/', $hote)) {
            return false;
        }
        if (app()->runningUnitTests()) {
            return ! str_ends_with($hote, '.interne');
        }
        $ips = array_merge(gethostbynamel($hote) ?: [], array_column(@dns_get_record($hote, DNS_AAAA) ?: [], 'ipv6'));

        return $ips && ! array_filter($ips, fn ($ip) => ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
    }

    /** Règles du site pour les robots, relues chaque jour. */
    public function autorise(string $url): bool
    {
        $u = parse_url($url);
        $regles = Cache::remember('radar-robots:'.$u['host'], now()->addDay(), function () use ($u) {
            $r = $this->lire('https://'.$u['host'].'/robots.txt');

            return $r?->successful() ? mb_strcut($r->body(), 0, 60000) : '';
        });

        return self::permis($regles, ($u['path'] ?? '/').(isset($u['query']) ? '?'.$u['query'] : ''));
    }

    /** La règle la plus précise du groupe « User-agent: * » l'emporte. */
    public static function permis(string $robots, string $chemin): bool
    {
        $mieux = [-1, true];
        $groupe = false;
        $avant = '';
        foreach (preg_split('/\R/', $robots) as $l) {
            if (! preg_match('/^\s*([\w-]+)\s*:\s*(.*?)\s*$/', preg_replace('/#.*/', '', $l), $m)) {
                continue;
            }
            [$cle, $v] = [strtolower($m[1]), $m[2]];
            if ($cle === 'user-agent') {
                $groupe = ($avant === 'user-agent' && $groupe) || $v === '*';
            } elseif ($groupe && in_array($cle, ['allow', 'disallow'], true) && $v !== '') {
                $motif = '~^'.str_replace(['\*', '\$'], ['.*', '$'], preg_quote($v, '~')).'~';
                if (preg_match($motif, $chemin) && (strlen($v) > $mieux[0] || (strlen($v) === $mieux[0] && $cle === 'allow'))) {
                    $mieux = [strlen($v), $cle === 'allow'];
                }
            }
            $avant = $cle;
        }

        return $mieux[1];
    }

    private function flux(string $html, string $url): ?string
    {
        preg_match_all('/<link\b[^>]*type=["\']application\/rss\+xml["\'][^>]*>/i', $html, $m);
        foreach ($m[0] as $b) {
            if (! preg_match('/comment/i', $b) && preg_match('/href=["\']([^"\']+)/i', $b, $h)) {
                return Lecteur::adresse(html_entity_decode($h[1]), $url);
            }
        }

        return null;
    }
}
