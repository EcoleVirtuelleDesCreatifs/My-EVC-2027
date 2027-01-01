<?php

use Illuminate\Support\Facades\Schedule;

/* Tâches planifiées : sur le serveur, une seule ligne cron suffit :
   * * * * * cd /chemin/vers/my-evc && php artisan schedule:run >> /dev/null 2>&1 */
Schedule::command('evc:penalites')->dailyAt('06:00')->timezone('Africa/Abidjan')->withoutOverlapping();
Schedule::command('evc:relances')->dailyAt('08:30')->timezone('Africa/Abidjan')->withoutOverlapping();
Schedule::command('evc:excellence')->dailyAt('08:50')->timezone('Africa/Abidjan')->withoutOverlapping();
Schedule::command('evc:stages')->dailyAt('08:40')->timezone('Africa/Abidjan')->withoutOverlapping();
Schedule::command('evc:rappels-projets')->dailyAt('09:10')->timezone('Africa/Abidjan')->withoutOverlapping();
Schedule::command('evc:projets-auto')->everyMinute()->withoutOverlapping();
Schedule::command('evc:paiements')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('evc:relances-test')->hourly()->between('8:00', '19:00')->timezone('Africa/Abidjan')->withoutOverlapping();
Schedule::command('evc:radar')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('evc:campagnes')->everyMinute()->withoutOverlapping(10);
Schedule::command('evc:whatsapp')->everyMinute()->withoutOverlapping(10);
Schedule::command('evc:articles-moteurs')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('queue:prune-failed')->weekly();
Schedule::command('registre:sync')->everyTenMinutes()->withoutOverlapping();
