<?php

namespace App\Http\Controllers;

use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
use App\Services\XpayeClient;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Notifications envoyées par XPaye : signature vérifiée, puis paiement relu par l'API. */
class XpayeWebhookController extends Controller
{
    public function __invoke(Request $request, OnlinePaymentService $svc)
    {
        abort_unless(XpayeClient::signatureValide($request->getContent(), $request->header('Xpaye-Signature')), 401);
        $id = $request->json('data.object.id');
        $x = is_string($id) ? OnlinePayment::where('provider_id', $id)->first() : null;   // le compte peut servir à d'autres sites
        try {
            $x && $svc->verifier($x);
        } catch (ValidationException) {
            return response()->json(['message' => 'À renvoyer.'], 503);
        }

        return response()->json(['ok' => true]);
    }
}
