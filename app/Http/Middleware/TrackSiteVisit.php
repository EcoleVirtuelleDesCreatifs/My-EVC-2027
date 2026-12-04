<?php

namespace App\Http\Middleware;

use App\Models\SiteVisit;
use App\Services\GeoIpService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journalise les visites des pages publiques du site (audience : pays, ville, pages vues).
 * L'IP n'est jamais stockée : seule une empreinte anonymisée et le résultat de géolocalisation.
 */
class TrackSiteVisit
{
    /** Préfixes exclus : espace MY EVC, fichiers, flux techniques. */
    private const EXCLUS = [
        'myevc', 'myevc/*', 'livewire/*', 'storage/*', 'fichiers/*',
        'connexion', 'deconnexion', 'mot-de-passe-oublie', 'reinitialiser/*',
        'sitemap.xml', 'robots.txt', 'up', 'candidature/*/questionnaire',
    ];

    private const BOT = '/bot|crawl|spider|slurp|bingpreview|facebookexternal|embedly|quora|whatsapp|curl|wget|python|httpclient|headless|lighthouse|uptime|monitor|scraper/i';

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if (! $request->isMethod('GET') || $request->ajax() || $request->is(self::EXCLUS)
                || $request->user() || $response->getStatusCode() !== 200
                || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
                || preg_match(self::BOT, (string) $request->userAgent())) {
                return;
            }

            $geo = app(GeoIpService::class);
            $ref = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);
            $host = $ref && $ref !== $request->getHost() ? $ref : null;
            // Attribution de première touche mémorisée en session par CaptureCampaign.
            $attribution = $request->hasSession() ? (array) $request->session()->get(CaptureCampaign::KEY, []) : [];

            SiteVisit::create([
                'visitor' => $geo->empreinte($request->ip(), $request->userAgent()),
                'path' => '/'.ltrim($request->path(), '/'),
                'referrer_host' => $host,
                'channel' => self::canal($attribution, $host),
                'source' => $attribution['source'] ?? $host,
                'device' => self::appareil($request->userAgent()),
                'created_at' => now(),
            ] + $geo->resolve($request->ip()));
        } catch (\Throwable) {
            // La mesure d'audience ne doit jamais faire échouer une page publique.
        }
    }

    /** Classe l'acquisition de la session : publicité, campagne, réseaux sociaux, recherche, référent ou direct. */
    private static function canal(array $a, ?string $refererHost): string
    {
        $source = strtolower((string) ($a['source'] ?? $refererHost ?? ''));
        $medium = strtolower((string) ($a['medium'] ?? ''));

        if (($a['click'] ?? null) || $medium === 'cpc') {
            return 'Publicité';
        }
        if (preg_match('/facebook|fb\.|instagram|tiktok|twitter|t\.co|x\.com|linkedin|whatsapp|wa\.me|telegram|pinterest|youtube|snap/', $source)) {
            return 'Réseaux sociaux';
        }
        if (preg_match('/google|bing|yahoo|duckduckgo|ecosia|baidu|yandex|qwant/', $source)) {
            return 'Recherche';
        }
        if ($medium && $medium !== 'referral') {
            return 'Campagne';
        }
        if ($medium === 'referral' || $refererHost) {
            return 'Référent';
        }

        return 'Direct';
    }

    private static function appareil(?string $ua): ?string
    {
        if (! $ua) {
            return null;
        }
        if (preg_match('/tablet|ipad/i', $ua)) {
            return 'tablette';
        }
        if (preg_match('/mobi|android|iphone/i', $ua)) {
            return 'mobile';
        }

        return 'ordinateur';
    }
}
