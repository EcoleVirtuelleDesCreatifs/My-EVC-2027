<?php

namespace App\Console\Commands;

use App\Models\Campagne;
use Illuminate\Console\Command;

/** Envoi progressif : quelques e-mails par minute, pour rester dans les limites de l'hébergeur et éviter le classement en indésirable. */
class Campagnes extends Command
{
    public const PAR_MINUTE = 5;

    protected $signature = 'evc:campagnes';

    protected $description = 'Envoie les prochains e-mails des campagnes en attente';

    public function handle(): int
    {
        $reste = self::PAR_MINUTE;
        foreach (Campagne::where('canal', 'email')->whereNull('stopped_at')->whereHas('envois', fn ($q) => $q->where('etat', 'attente'))->orderBy('id')->get() as $c) {
            $reste -= $c->expedier($reste);
            if ($reste <= 0) {
                break;
            }
        }

        return self::SUCCESS;
    }
}
