<?php

namespace App\Console\Commands;

use App\Enums\ServiceRequestStatus;
use App\Mail\ServiceRequests\DdiDocumentsReminder;
use App\Models\ServiceRequest;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;

class RemindPendingDdiDocuments extends Command
{
    protected $signature = 'service-requests:remind-ddi';

    protected $description = 'Recuerda por correo al cliente los documentos pendientes de las Debidas Diligencias Intensificadas (config compliance.ddi_reminders).';

    public function handle(): int
    {
        $config = (array) config('compliance.ddi_reminders');
        $sent = 0;

        ServiceRequest::query()
            ->where('status', ServiceRequestStatus::Intensified)
            ->whereNotNull('ddi_requested_docs')->where('ddi_requested_docs', '!=', '')
            ->whereNull('ddi_docs_uploaded_at')
            ->where('intensified_at', '<=', now()->subHours(max(1, (int) $config['first_after_hours'])))
            ->where('ddi_reminders_sent', '<', max(0, (int) $config['max']))
            ->where(fn (Builder $q) => $q->whereNull('ddi_last_reminder_at')
                ->orWhere('ddi_last_reminder_at', '<=', now()->subHours(max(1, (int) $config['repeat_every_hours']))))
            ->with('user')
            ->each(function (ServiceRequest $request) use (&$sent) {
                if (blank($request->user?->email)) {
                    return;
                }

                Mail::to($request->user)->queue(new DdiDocumentsReminder($request));
                $request->forceFill(['ddi_reminders_sent' => $request->ddi_reminders_sent + 1, 'ddi_last_reminder_at' => now()])->save();
                $sent++;
            });

        $this->info("Recordatorios enviados: {$sent}");

        return self::SUCCESS;
    }
}
