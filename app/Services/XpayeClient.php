<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/** Appels à l'API XPaye (docs.xpaye.africa). La clé secrète et le secret des webhooks sont chiffrés en base. */
class XpayeClient
{
    private const URLS = ['live' => 'https://api-v2.xpaye.africa/v1', 'test' => 'https://api-sandbox-v2.xpaye.africa/v1'];

    public const FORMAT_CLE = '/\Axp_(live|test)_sk_[A-Za-z0-9_-]{8,200}\z/';

    public static function secret(string $nom): ?string
    {
        try {
            return ($v = Setting::get($nom)) ? Crypt::decryptString($v) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function ranger(string $nom, ?string $valeur): void
    {
        Setting::put($nom, $valeur ? Crypt::encryptString($valeur) : null);
    }

    public function configured(): bool
    {
        return (bool) self::secret('xpaye_cle');
    }

    public function live(): bool
    {
        return str_starts_with((string) self::secret('xpaye_cle'), 'xp_live_');
    }

    /** @throws ValidationException message lisible, sans détail technique ni clé */
    public function appel(string $method, string $path, array $data = [], ?string $idempotence = null, ?string $cle = null): array
    {
        $cle ??= (string) self::secret('xpaye_cle');
        if (! preg_match(self::FORMAT_CLE, $cle, $m)) {
            throw ValidationException::withMessages(['xpaye' => 'Le paiement en ligne n’est pas disponible pour le moment.']);
        }
        try {
            $http = Http::baseUrl(self::URLS[$m[1]])->withToken($cle)->acceptJson()->asJson()->connectTimeout(5)->timeout(20)->withoutRedirecting()
                ->withHeaders($idempotence ? ['Idempotency-Key' => $idempotence] : []);
            $r = $method === 'post' ? $http->post($path, $data ?: (object) []) : $http->get($path, $data);
        } catch (ConnectionException) {
            throw ValidationException::withMessages(['xpaye' => 'XPaye ne répond pas. Réessayez dans quelques minutes.']);
        }
        if (! $r->successful()) {
            $code = (string) $r->json('error.code');
            logger()->warning('XPaye : appel refusé', ['chemin' => $path, 'http' => $r->status(), 'code' => $code, 'champ' => $r->json('error.param'), 'requete' => $r->header('Xpaye-Request-Id')]);
            throw ValidationException::withMessages(['xpaye' => match (true) {
                in_array($code, ['authentication_required', 'api_key_invalid'], true) => 'XPaye refuse la clé enregistrée. Prévenez l’administration.',
                in_array($code, ['scope_missing', 'ip_not_allowed', 'domain_not_allowed'], true) => 'La clé XPaye n’a pas tous les droits nécessaires. Prévenez l’administration.',
                $code === 'amount_too_small' => 'Ce montant est trop faible pour un paiement en ligne.',
                $code === 'amount_too_large' => 'Ce montant dépasse le maximum autorisé en une fois. Payez en plusieurs versements.',
                default => 'XPaye n’a pas pu traiter la demande. Réessayez dans quelques minutes.',
            }]);
        }

        return (array) $r->json();
    }

    /** Vérifie l'en-tête « Xpaye-Signature: t=…,v1=… » sur le corps brut reçu. */
    public static function signatureValide(string $corps, ?string $entete): bool
    {
        $secret = self::secret('xpaye_webhook');
        if (! $secret || ! preg_match('/(?:^|,)\s*t=(\d{1,12})(?:,|$)/', (string) $entete, $t) || abs(time() - (int) $t[1]) > 300) {
            return false;
        }
        preg_match_all('/(?:^|,)\s*v1=([a-f0-9]{64})/', (string) $entete, $v);
        $attendu = hash_hmac('sha256', $t[1].'.'.$corps, $secret);

        return collect($v[1])->contains(fn ($x) => hash_equals($attendu, $x));
    }
}
