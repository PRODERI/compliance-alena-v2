<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Tareas programadas (v1: routes/console.php). En el servidor corre `php artisan schedule:run` cada minuto.
 * Durante la convivencia con v1 (D9), SOLO una de las dos aplicaciones debe correr los comandos de soporte,
 * para no enviar correos dobles: en v2 se apagan con SUPPORT_SCHEDULER_ENABLED=false (ver docs/despliegue.md).
 */
Schedule::command('backup:run --only-db')->dailyAt('20:00')->onOneServer();
Schedule::command('backup:clean')->dailyAt('20:05')->onOneServer();
Schedule::command('backup:monitor')->dailyAt('20:30')->onOneServer();

$support = fn () => (bool) config('support.scheduler_enabled');

Schedule::command('support:close-expired')->everyTenMinutes()->when($support)->withoutOverlapping()->onOneServer();
Schedule::command('support:send-close-reminders')->hourly()->when($support)->withoutOverlapping()->onOneServer();
Schedule::command('support:escalate-unassigned')->everyThirtyMinutes()->when($support)->withoutOverlapping()->onOneServer();
Schedule::command('support:unassigned-digest')->hourly()->when($support)->withoutOverlapping()->onOneServer();
Schedule::command('support:release-orphans')->daily()->when($support)->withoutOverlapping()->onOneServer();

Schedule::command('assistant:prune')->dailyAt('03:30')->onOneServer();
Schedule::command('service-requests:remind-ddi')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('service-requests:remind-rejected')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('assistant:close-idle')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
