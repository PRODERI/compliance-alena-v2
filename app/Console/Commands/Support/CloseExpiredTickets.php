<?php

namespace App\Console\Commands\Support;

use App\Services\Support\TicketWorkflowService;
use Illuminate\Console\Command;

final class CloseExpiredTickets extends Command
{
    protected $signature = 'support:close-expired';

    protected $description = 'Cierra los tickets resueltos cuyo plazo de respuesta del cliente ya venció';

    public function handle(TicketWorkflowService $workflow): int
    {
        $this->info('Tickets cerrados por tiempo: '.$workflow->closeExpired());

        return self::SUCCESS;
    }
}
