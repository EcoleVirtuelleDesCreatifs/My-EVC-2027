<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\WhatsappApi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Adresse appelée par WhatsApp : vérification à la connexion (GET), puis messages reçus et accusés (POST). */
class WhatsappWebhookController extends Controller
{
    public function verifier(Request $r, string $jeton)
    {
        $attendu = (string) Setting::get('wa_jeton');
        abort_unless($attendu !== '' && hash_equals($attendu, $jeton) && $r->query('hub_mode') === 'subscribe' && hash_equals($attendu, (string) $r->query('hub_verify_token')), 403);

        return response((string) $r->query('hub_challenge'))->header('Content-Type', 'text/plain');
    }

    public function recevoir(Request $r, string $jeton, WhatsappApi $wa)
    {
        $ok = WhatsappApi::authentique($jeton, $r->getContent(), $r->header('X-Hub-Signature-256'));
        // Témoin affiché dans l'onglet Connexion. Une adresse inconnue ne laisse aucune trace.
        if ($ok || hash_equals((string) Setting::get('wa_jeton'), $jeton)) {
            Cache::put(WhatsappApi::TEMOIN, ['le' => now()->toDateTimeString(), 'ok' => $ok], now()->addDays(60));
        }
        abort_unless($ok, 401);
        $wa->recevoir((array) $r->json()->all());

        return response()->json(['ok' => true]);
    }
}
