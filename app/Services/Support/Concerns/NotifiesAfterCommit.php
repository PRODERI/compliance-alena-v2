<?php

namespace App\Services\Support\Concerns;

use App\Services\Support\TicketNotificationService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Envía notificaciones DESPUÉS de confirmar la transacción en curso (o de inmediato si no hay),
 * y garantiza que un fallo de correo jamás rompa el flujo que lo originó.
 *
 * @property TicketNotificationService $notifications
 */
trait NotifiesAfterCommit
{
    /** @param  callable(TicketNotificationService): mixed  $send */
    protected function notify(callable $send): void
    {
        DB::afterCommit(function () use ($send) {
            try {
                $send($this->notifications);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }
}
