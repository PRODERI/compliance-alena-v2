<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tareas programadas (v1: routes/console.php). En el servidor corre `php artisan schedule:run` cada minuto.
 * Durante la convivencia con v1 (D9), SOLO una de las dos aplicaciones debe correr los comandos de soporte,
 * para no enviar correos dobles (ver docs/PLAN.md, P10).
 */
Schedule::command('backup:run --only-db')->dailyAt('20:00');
Schedule::command('backup:clean')->dailyAt('20:05');

Schedule::command('support:close-expired')->everyTenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('support:send-close-reminders')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('support:escalate-unassigned')->everyThirtyMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('support:unassigned-digest')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('support:release-orphans')->daily()->withoutOverlapping()->onOneServer();
