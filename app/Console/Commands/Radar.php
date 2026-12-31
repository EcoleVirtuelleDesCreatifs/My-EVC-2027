<?php

namespace App\Console\Commands;

use App\Models\JobLead;
use App\Services\Radar\RadarJob;
use App\Services\Radar\Reglages;
use Illuminate\Console\Command;

class Radar extends Command
{
    protected $signature = 'evc:radar {--source= : Une seule source} {--renoter : Remet les annonces non triées à la note des règles actuelles}';

    protected $description = 'Radar Job EVC : relit les sites d’emploi et note les nouvelles offres';

    public function handle(RadarJob $radar): int
    {
        if ($this->option('renoter')) {
            $this->line($radar->renoter().' annonces renotées, '.JobLead::aTrier()->count().' à trier.');

            return self::SUCCESS;
        }
        $cles = $this->option('source') ? [$this->option('source')] : $radar->dues();
        $utiles = 0;
        foreach ($cles as $cle) {
            if (! isset(Reglages::sources()[$cle])) {
                $this->error('Source inconnue : '.$cle);

                return self::FAILURE;
            }
            $r = $radar->scanner($cle);
            $utiles += $r['utiles'];
            $this->line("$cle : {$r['etat']}, {$r['lues']} lues, {$r['nouvelles']} nouvelles, {$r['utiles']} utiles {$r['message']}");
        }
        $radar->prevenir($utiles);
        JobLead::whereIn('status', ['nouvelle', 'ecartee', 'doublon'])->where('created_at', '<', now()->subDays(60))->delete();

        return self::SUCCESS;
    }
}
