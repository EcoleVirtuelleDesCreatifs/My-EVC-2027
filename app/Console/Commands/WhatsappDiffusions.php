<?php

namespace App\Console\Commands;

use App\Models\Campagne;
use App\Models\User;
use App\Notifications\Avis;
use App\Services\WhatsappApi;
use App\Services\WhatsappSuspendu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Fait partir les diffusions WhatsApp validées et arrivées à leur heure, petit à petit, entre 8 h et 20 h. */
class WhatsappDiffusions extends Command
{
    public const PAR_MINUTE = 15;

    public const PAUSE = 'whatsapp-pause';

    protected $signature = 'evc:whatsapp';

    protected $description = 'Envoie les messages des diffusions WhatsApp validées';

    public function handle(WhatsappApi $wa): int
    {
        $heure = now()->timezone('Africa/Abidjan')->hour;
        $a = Campagne::where('canal', 'wa_auto')->whereNull('stopped_at')->whereNotNull('validee_le')->where('programmee_le', '<=', now())->whereHas('envois', fn ($q) => $q->where('etat', 'attente'))->orderBy('programmee_le')->get();
        if ($a->isEmpty() || $heure < 8 || $heure >= 20 || Cache::has(self::PAUSE)) {
            return self::SUCCESS;
        }
        $reste = min(self::PAR_MINUTE, WhatsappApi::plafond() - WhatsappApi::joints24h());
        foreach ($a as $c) {
            if ($reste <= 0) {
                break;
            }
            try {
                $reste -= $c->expedierWhatsapp($reste, $wa);
            } catch (WhatsappSuspendu $e) {
                if ($e->passager) {
                    Cache::put(self::PAUSE, $e->getMessage(), now()->addHour());

                    break;
                }
                $c->update(['stopped_at' => now(), 'arret_motif' => $e->getMessage()]);
                foreach (User::permission('admin.messages')->get() as $u) {
                    rescue(fn () => $u->notify(new Avis('Diffusion WhatsApp arrêtée', $c->sujet.' : '.$e->getMessage(), route('admin.whatsapp'), 'fa-triangle-exclamation', 'warn')));
                }
            }
        }

        return self::SUCCESS;
    }
}
