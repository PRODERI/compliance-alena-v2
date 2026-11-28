<?php

namespace App\Console\Commands;

use App\Enums\ServiceRequestStatus;
use App\Mail\ServiceRequests\RejectionReminder;
use App\Models\ServiceRequest;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class RemindRejectedRequests extends Command
{
    protected $signature = 'service-requests:remind-rejected';

    protected $description = 'Recuerda por correo al cliente que tiene una solicitud rechazada por corregir (config compliance.rejection_reminders).';

    public function handle(): int
    {
        $config = (array) config('compliance.rejection_reminders');
        $max = (int) $config['max'];
        $sent = 0;

        ServiceRequest::query()
            ->where('status', ServiceRequestStatus::Rejected)
            ->where('rejected_at', '<=', now()->subHours(max(1, (int) $config['first_after_hours'])))
            ->when($max > 0, fn (Builder $q) => $q->where('rejection_reminders_sent', '<', $max))
            ->where(fn (Builder $q) => $q->whereNull('rejection_last_reminder_at')
                ->orWhere('rejection_last_reminder_at', '<=', now()->subHours(max(1, (int) $config['repeat_every_hours']))))
            ->with('user')
            ->each(function (ServiceRequest $request) use (&$sent) {
                if (blank($request->user?->email)) {
                    return;
                }

                Mail::to($request->user)->queue(new RejectionReminder($request));
                $request->forceFill(['rejection_reminders_sent' => $request->rejection_reminders_sent + 1, 'rejection_last_reminder_at' => now()])->save();
                $sent++;
            });

        $this->info("Recordatorios enviados: {$sent}");

        return self::SUCCESS;
    }
}
