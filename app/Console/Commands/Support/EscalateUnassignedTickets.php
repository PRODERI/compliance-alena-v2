<?php

namespace App\Console\Commands\Support;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Services\Support\TicketEventRecorder;
use App\Services\Support\TicketNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class EscalateUnassignedTickets extends Command
{
    protected $signature = 'support:escalate-unassigned';

    protected $description = 'Escala a los supervisores los tickets que llevan demasiado tiempo sin asignar';

    public function handle(TicketEventRecorder $events, TicketNotificationService $notifications): int
    {
        $now = now();
        $threshold = $now->copy()->subHours((int) Setting::get('unassigned_escalation_hours'));
        $active = array_map(fn (TicketStatus $s) => $s->value, TicketStatus::active());
        $claimed = collect();

        Ticket::query()
            ->whereIn('status', $active)
            ->whereNull('assigned_to')
            ->whereNull('escalated_at')
            ->where('created_at', '<=', $threshold)
            ->chunkById(100, function ($tickets) use ($events, $now, $active, $claimed) {
                foreach ($tickets as $ticket) {
                    $won = DB::transaction(function () use ($ticket, $events, $now, $active) {
                        $affected = Ticket::query()
                            ->whereKey($ticket->getKey())
                            ->whereIn('status', $active)
                            ->whereNull('assigned_to')
                            ->whereNull('escalated_at')
                            ->update(['escalated_at' => $now, 'unassigned_alert_sent_at' => $now]);

                        if ($affected === 0) {
                            return false;
                        }

                        $events->record($ticket, null, 'escalated');

                        return true;
                    });

                    if ($won) {
                        $ticket->forceFill(['escalated_at' => $now, 'unassigned_alert_sent_at' => $now])->syncOriginal();
                        $claimed->push($ticket);
                    }
                }
            });

        if ($claimed->isNotEmpty()) {
            try {
                $notifications->unassignedEscalation($claimed);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->info('Tickets escalados: '.$claimed->count());

        return self::SUCCESS;
    }
}
