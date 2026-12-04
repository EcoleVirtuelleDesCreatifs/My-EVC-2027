<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Géolocalisation d'une IP via ipwho.is (gratuit, sans clé). Résultat mis en cache durablement par IP. */
class GeoIpService
{
    /** @return array{country_code: ?string, country: ?string, city: ?string} */
    public function resolve(?string $ip): array
    {
        $vide = ['country_code' => null, 'country' => null, 'city' => null];
        if (! $ip || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return $vide;
        }

        return Cache::rememberForever('geoip:'.$ip, function () use ($ip, $vide) {
            try {
                $r = Http::timeout(3)->get("https://ipwho.is/{$ip}", ['fields' => 'success,country,country_code,city']);
                if (! $r->ok() || ! ($r->json('success') ?? false)) {
                    return $vide;
                }

                return [
                    'country_code' => $r->json('country_code'),
                    'country' => $r->json('country'),
                    'city' => $r->json('city'),
                ];
            } catch (\Throwable) {
                return $vide;
            }
        });
    }

    /** Empreinte anonymisée et stable d'un visiteur : IP + navigateur salés par la clé applicative. */
    public function empreinte(?string $ip, ?string $userAgent): string
    {
        return hash('sha256', ($ip ?? '?').'|'.($userAgent ?? '?').'|'.config('app.key'));
    }
}
