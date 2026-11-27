<?php

namespace App\Console\Commands\Support;

use App\Services\Support\TicketAssignmentService;
use Illuminate\Console\Command;

final class ReleaseOrphanTickets extends Command
{
    protected $signature = 'support:release-orphans';

    protected $description = 'Libera los tickets asignados a usuarios que ya no son agentes de soporte';

    public function handle(TicketAssignmentService $assignment): int
    {
        $this->info('Tickets liberados: '.$assignment->releaseOrphans());

        return self::SUCCESS;
    }
}
