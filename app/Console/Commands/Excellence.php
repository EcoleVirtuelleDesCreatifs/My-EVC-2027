<?php

namespace App\Console\Commands;

use App\Services\ExcellenceService;
use Illuminate\Console\Command;

class Excellence extends Command
{
    protected $signature = 'evc:excellence';

    protected $description = 'EVC Excellence : rappels du jury et du Studio Intensif, alertes des étudiants';

    public function handle(ExcellenceService $svc): int
    {
        $n = $svc->quotidien();
        $this->info($n['jury'].' rappel(s) de jury, '.$n['jures'].' rappel(s) aux jurés, '.$n['intensif'].' rappel(s) de Studio Intensif, '.$n['alertes'].' alerte(s).');

        return self::SUCCESS;
    }
}
