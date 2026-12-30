<?php

namespace App\Console\Commands;

use App\Models\OnlinePayment;
use App\Services\OnlinePaymentService;
use App\Services\XpayeClient;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/** Filet de sécurité : relit les paiements restés ouverts si une notification XPaye s'est perdue. */
class PaiementsEnLigne extends Command
{
    protected $signature = 'evc:paiements';

    protected $description = 'Vérifie chez XPaye les paiements en ligne non terminés';

    public function handle(OnlinePaymentService $svc, XpayeClient $client): int
    {
        if (! $client->configured()) {
            return self::SUCCESS;
        }
        OnlinePayment::whereIn('status', OnlinePayment::OUVERTS)->where('created_at', '<', now()->subDays(3))->update(['status' => 'expire']);
        foreach (OnlinePayment::whereIn('status', OnlinePayment::OUVERTS)->whereNotNull('provider_id')->where('created_at', '<', now()->subMinutes(2))->oldest('updated_at')->limit(20)->get() as $x) {
            try {
                $svc->verifier($x)->touch();
            } catch (ValidationException $e) {
                $x->touch();
                $this->warn($x->reference.' : '.$e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
