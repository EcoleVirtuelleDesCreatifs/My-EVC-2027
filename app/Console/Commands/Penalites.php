<?php

namespace App\Console\Commands;

use App\Models\PaymentSchedule;
use App\Models\Setting;
use App\Services\PenaltyService;
use Illuminate\Console\Command;

/** Chaque matin : ajoute la pénalité aux soldes non réglés à temps (étudiants actifs seulement). */
class Penalites extends Command
{
    protected $signature = 'evc:penalites {--dry-run : Afficher sans appliquer}';

    protected $description = 'Appliquer les pénalités de retard de paiement';

    public function handle(PenaltyService $svc): int
    {
        $depuis = Setting::get('penalite_depuis');
        $n = 0;
        if ($depuis) {
            $soldes = PaymentSchedule::with('student.user', 'student.schedules.formation', 'student.payments', 'formation')
                ->whereHas('student', fn ($q) => $q->debiteurs()->where('status', 'actif'))->whereNull('penalty_for_id')
                ->whereDate('due_on', '>=', $depuis)->whereDate('due_on', '<', now()->toDateString())->get();
            foreach ($soldes as $s) {
                if (! $svc->applicable($s)) {
                    continue;
                }
                $this->line(($this->option('dry-run') ? '[test] ' : '').$s->student->matricule.' — '.$s->label.' — '.fcfa(PenaltyService::montant()));
                $n += $this->option('dry-run') || rescue(fn () => $svc->appliquer($s)) ? 1 : 0;
            }
        }
        $this->info("$n pénalité(s) de retard".($this->option('dry-run') ? ' (test, rien appliqué)' : '').'.');

        return self::SUCCESS;
    }
}
