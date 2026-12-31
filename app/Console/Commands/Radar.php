<?php

namespace App\Console\Commands;

use App\Models\JobLead;
use App\Services\Radar\Lecteur;
use App\Services\Radar\RadarJob;
use Illuminate\Console\Command;

class Radar extends Command
{
    protected $signature = 'evc:radar {--source= : Une seule source}';

    protected $description = 'Radar Job EVC : relit les sites d’emploi et note les nouvelles offres';

    public function handle(RadarJob $radar): int
    {
        $cles = $this->option('source') ? [$this->option('source')] : $radar->dues();
        $utiles = 0;
        foreach ($cles as $cle) {
            if (! isset(Lecteur::SOURCES[$cle])) {
                $this->error('Source inconnue : '.$cle);

                return self::FAILURE;
            }
            $r = $radar->scanner($cle);
            $utiles += $r['utiles'];
            $this->line("$cle : {$r['etat']}, {$r['lues']} lues, {$r['nouvelles']} nouvelles, {$r['utiles']} utiles {$r['message']}");
        }
        $radar->prevenir($utiles);
        JobLead::whereIn('status', ['nouvelle', 'ecartee'])->where('created_at', '<', now()->subDays(60))->delete();

        return self::SUCCESS;
    }
}
