<?php

namespace App\Console\Commands\Support;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Ticket;
use App\Services\Support\TicketNotificationService;
use Illuminate\Console\Command;

final class SendUnassignedDigest extends Command
{
    protected $signature = 'support:unassigned-digest';

    protected $description = 'Envía a los agentes el resumen de tickets en atención que siguen sin asignar';

    public function handle(TicketNotificationService $notifications): int
    {
        $tickets = Ticket::query()
            ->whereIn('status', array_map(fn (TicketStatus $s) => $s->value, TicketStatus::active()))
            ->whereNull('assigned_to')
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit(50)
            ->get();

        if ($tickets->isNotEmpty()) {
            $notifications->unassignedDigest($tickets);
        }

        $this->info('Tickets sin asignar en el resumen: '.$tickets->count());

        return self::SUCCESS;
    }
}
