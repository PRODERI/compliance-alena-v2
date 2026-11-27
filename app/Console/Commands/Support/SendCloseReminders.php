<?php

namespace App\Console\Commands\Support;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Services\Support\TicketEventRecorder;
use App\Services\Support\TicketNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class SendCloseReminders extends Command
{
    protected $signature = 'support:send-close-reminders';

    protected $description = 'Avisa a los clientes con tickets resueltos que pronto se cerrarán automáticamente';

    public function handle(TicketEventRecorder $events, TicketNotificationService $notifications): int
    {
        $now = now();
        $limit = $now->copy()->addHours((int) Setting::get('close_reminder_hours'));
        $sent = 0;

        Ticket::query()
            ->where('status', TicketStatus::Resolved->value)
            ->where('closes_at', '>', $now)
            ->where('closes_at', '<=', $limit)
            ->whereNull('close_reminder_sent_at')
            ->chunkById(100, function ($tickets) use ($events, $notifications, $now, &$sent) {
                foreach ($tickets as $ticket) {
                    $claimed = DB::transaction(function () use ($ticket, $events, $now) {
                        $affected = Ticket::query()
                            ->whereKey($ticket->getKey())
                            ->where('status', TicketStatus::Resolved->value)
                            ->whereNull('close_reminder_sent_at')
                            ->update(['close_reminder_sent_at' => $now]);

                        if ($affected === 0) {
                            return false;
                        }

                        $events->record($ticket, null, 'reminder_sent');

                        return true;
                    });

                    if (! $claimed) {
                        continue;
                    }

                    $sent++;
                    $ticket->forceFill(['close_reminder_sent_at' => $now])->syncOriginal();

                    try {
                        $notifications->closeReminder($ticket);
                    } catch (\Throwable $e) {
                        report($e);
                    }
                }
            });

        $this->info("Recordatorios enviados: {$sent}");

        return self::SUCCESS;
    }
}
