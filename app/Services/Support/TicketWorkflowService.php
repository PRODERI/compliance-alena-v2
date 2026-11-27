<?php

namespace App\Services\Support;

use App\Enums\Support\CloseReason;
use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Models\Support\AttentionLog;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\TicketPolicy;
use App\Services\Support\Concerns\NotifiesAfterCommit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Flujo de estados del ticket: cambio manual de estado y prioridad, resolución, cierre y reapertura.
 * Cada método autoriza antes y otra vez con la fila bloqueada, deja su evento en la bitácora
 * y notifica solo después de confirmar la transacción.
 */
class TicketWorkflowService
{
    use NotifiesAfterCommit;

    private const NOTE_MAX = 10000;

    /** Cambios de estado manuales permitidos; resolved y closed solo por sus métodos. */
    private const MANUAL_TRANSITIONS = [
        'assigned' => ['in_progress', 'waiting_customer'],
        'in_progress' => ['waiting_customer'],
        'waiting_customer' => ['in_progress'],
    ];

    public function __construct(
        private readonly TicketEventRecorder $events,
        private readonly TicketNotificationService $notifications,
        private readonly TicketSlaService $sla,
    ) {}

    /** @return list<TicketStatus> */
    public static function manualTargets(TicketStatus $from): array
    {
        return array_map(fn (string $value) => TicketStatus::from($value), self::MANUAL_TRANSITIONS[$from->value] ?? []);
    }

    public function setStatus(Ticket $ticket, TicketStatus $to, User $actor): Ticket
    {
        $this->guard($ticket, $actor, 'work');

        return DB::transaction(function () use ($ticket, $to, $actor) {
            $ticket = $this->lock($ticket, $actor, 'work');
            $from = $ticket->status;

            if (! in_array($to->value, self::MANUAL_TRANSITIONS[$from->value] ?? [], true)) {
                throw new \DomainException("No se puede pasar el ticket de «{$from->label()}» a «{$to->label()}» manualmente.");
            }

            $ticket->forceFill(['status' => $to, 'last_activity_at' => now()])->save();
            $this->events->record($ticket, $actor, 'status_changed', $from->value, $to->value);
            $this->notify(fn ($n) => $n->statusChanged($ticket, $from));

            return $ticket;
        });
    }

    public function setPriority(Ticket $ticket, TicketPriority $priority, User $actor): Ticket
    {
        $this->guard($ticket, $actor, 'work');

        return DB::transaction(function () use ($ticket, $priority, $actor) {
            $ticket = $this->lock($ticket, $actor, 'work');

            if (! in_array($ticket->status, TicketStatus::active(), true)) {
                throw new \DomainException('No se puede cambiar la prioridad de un ticket resuelto.');
            }
            if ($ticket->priority === $priority) {
                throw new \DomainException("El ticket ya tiene prioridad «{$priority->label()}».");
            }

            $from = $ticket->priority;
            $ticket->forceFill([
                'priority' => $priority,
                'resolution_due_at' => $this->sla->resolutionDue($priority, now()),
            ])->save();
            $this->events->record($ticket, $actor, 'priority_changed', $from?->value, $priority->value);

            return $ticket;
        });
    }

    public function resolve(Ticket $ticket, User $actor, string $note): Ticket
    {
        $this->guard($ticket, $actor, 'work');

        $note = trim($note);
        if ($note === '' || mb_strlen($note) > self::NOTE_MAX) {
            throw new \DomainException('Debes describir la solución antes de resolver el ticket.');
        }

        return DB::transaction(function () use ($ticket, $actor, $note) {
            $ticket = $this->lock($ticket, $actor, 'work');

            if ($ticket->isResolved()) {
                throw new \DomainException('Este ticket ya está resuelto.');
            }
            if ($ticket->assigned_to === null) {
                throw new \DomainException('Asigna el ticket antes de resolverlo.');
            }

            $from = $ticket->status;
            $now = now();

            $message = Message::create([
                'ticket_id' => $ticket->getKey(),
                'author_id' => $actor->getKey(),
                'body' => $note,
                'is_internal' => false,
            ]);

            $ticket->forceFill([
                'first_response_at' => $ticket->first_response_at ?? $now,
                'status' => TicketStatus::Resolved,
                'resolved_at' => $now,
                'closes_at' => $now->copy()->addDays((int) Setting::get('reopen_window_days')),
                'close_reminder_sent_at' => null,
                'last_activity_at' => $now,
            ])->save();

            AttentionLog::create([
                'ticket_id' => $ticket->getKey(),
                'agent_id' => $ticket->assigned_to,
                'category_id' => $ticket->category_id,
                'priority' => $ticket->priority?->value,
                'minutes_to_first_response' => $this->sla->businessMinutesBetween($ticket->created_at, $ticket->first_response_at),
                'minutes_to_resolution' => $this->sla->businessMinutesBetween($ticket->created_at, $now),
                'first_response_sla_met' => $ticket->first_response_due_at
                    ? $ticket->first_response_at->lte($ticket->first_response_due_at)
                    : null,
                'resolution_sla_met' => $ticket->resolution_due_at ? $now->lte($ticket->resolution_due_at) : null,
                'reopened_count' => $ticket->reopened_count,
                'rating' => null,
                'resolved_at' => $now,
            ]);

            $this->events->record($ticket, $actor, 'resolved', $from->value, TicketStatus::Resolved->value, [
                'message_id' => $message->getKey(),
            ]);
            $this->notify(fn ($n) => $n->ticketResolved($ticket));

            return $ticket;
        });
    }

    public function closeManually(Ticket $ticket, User $actor, CloseReason $reason, ?int $duplicateOfTicketId = null): Ticket
    {
        $this->guard($ticket, $actor, 'close');

        if ($reason === CloseReason::AutoTimeout) {
            throw new \DomainException('El cierre por tiempo lo realiza el sistema automáticamente.');
        }
        if ($reason === CloseReason::Admin && ! TicketPolicy::isManager($actor)) {
            throw new AuthorizationException('Solo un supervisor puede hacer un cierre administrativo.');
        }

        return DB::transaction(function () use ($ticket, $actor, $reason, $duplicateOfTicketId) {
            $ticket = $this->lock($ticket, $actor, 'close');
            $from = $ticket->status;

            if ($reason === CloseReason::Duplicate
                && ($duplicateOfTicketId === null
                    || (string) $duplicateOfTicketId === (string) $ticket->getKey()
                    || ! Ticket::query()->whereKey($duplicateOfTicketId)->where('requester_id', $ticket->requester_id)->exists())) {
                throw new \DomainException('Indica un ticket original válido.');
            }

            $now = now();
            $attrs = [
                'status' => TicketStatus::Closed,
                'closed_at' => $now,
                'closed_by' => $actor->getKey(),
                'close_reason' => $reason->value,
                'closes_at' => null,
                'last_activity_at' => $now,
            ];
            if ($reason === CloseReason::Duplicate) {
                $attrs['related_ticket_id'] = $duplicateOfTicketId;
            }
            $ticket->forceFill($attrs)->save();

            $this->events->record($ticket, $actor, 'closed', $from->value, TicketStatus::Closed->value, array_filter([
                'reason' => $reason->value,
                'duplicate_of' => $reason === CloseReason::Duplicate ? $duplicateOfTicketId : null,
            ]));
            $this->notify(fn ($n) => $n->ticketClosed($ticket));

            return $ticket;
        });
    }

    public function reopen(Ticket $ticket, User $actor): Ticket
    {
        Gate::forUser($actor)->authorize('reopen', $ticket);

        return DB::transaction(function () use ($ticket, $actor) {
            $ticket = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
            Gate::forUser($actor)->authorize('reopen', $ticket);

            return $this->applyReopen($ticket, $actor);
        });
    }

    /** Cierra los tickets resueltos cuya ventana de reapertura venció; devuelve cuántos cerró. */
    public function closeExpired(): int
    {
        $closed = 0;

        Ticket::query()
            ->where('status', TicketStatus::Resolved->value)
            ->where('closes_at', '<=', now())
            ->chunkById(100, function ($tickets) use (&$closed) {
                foreach ($tickets as $ticket) {
                    try {
                        $closed += $this->closeIfExpired($ticket) ? 1 : 0;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $closed;
    }

    /**
     * Reabre un ticket resuelto/cerrado SIN autorizar (quien llama ya validó permisos y ventana).
     * Conserva al agente si aún tiene permiso y no es el solicitante; si no, vuelve a "sin asignar".
     * Debe llamarse dentro de la transacción que ya bloqueó el ticket.
     */
    public function applyReopen(Ticket $ticket, ?User $actor): Ticket
    {
        $from = $ticket->status;

        $agent = $ticket->assigned_to ? User::find($ticket->assigned_to) : null;
        $keepAgent = $agent && TicketPolicy::isAgent($agent) && ! $ticket->isRequester($agent);

        $ticket->forceFill([
            'status' => $keepAgent ? TicketStatus::Assigned : TicketStatus::Open,
            'assigned_to' => $keepAgent ? $agent->getKey() : null,
            'reopened_count' => $ticket->reopened_count + 1,
            'resolved_at' => null,
            'closes_at' => null,
            'closed_at' => null,
            'closed_by' => null,
            'close_reason' => null,
            'close_reminder_sent_at' => null,
            'unassigned_alert_sent_at' => null,
            'escalated_at' => null,
            'last_activity_at' => now(),
        ])->save();

        $this->events->record($ticket, $actor, 'reopened', $from->value, $ticket->status->value, [
            'reopened_count' => $ticket->reopened_count,
        ]);

        $this->notify(fn ($n) => $n->ticketReopened($ticket));

        if ($ticket->reopened_count > (int) Setting::get('max_reopens')) {
            $this->notify(fn ($n) => $n->tooManyReopens($ticket));
        }

        return $ticket;
    }

    private function closeIfExpired(Ticket $ticket): bool
    {
        return DB::transaction(function () use ($ticket) {
            $now = now();

            // Condicional: si el cliente reabrió mientras tanto, ya no cumple y se omite.
            $updated = Ticket::query()
                ->whereKey($ticket->getKey())
                ->where('status', TicketStatus::Resolved->value)
                ->where('closes_at', '<=', $now)
                ->update([
                    'status' => TicketStatus::Closed->value,
                    'closed_at' => $now,
                    'closed_by' => null,
                    'close_reason' => CloseReason::AutoTimeout->value,
                    'closes_at' => null,
                    'last_activity_at' => $now,
                ]);

            if ($updated === 0) {
                return false;
            }

            $ticket = Ticket::query()->findOrFail($ticket->getKey());
            $this->events->record($ticket, null, 'closed', TicketStatus::Resolved->value, TicketStatus::Closed->value, [
                'reason' => CloseReason::AutoTimeout->value,
            ]);
            $this->notify(fn ($n) => $n->ticketClosed($ticket));

            return true;
        });
    }

    /** Primero "ver" (un ajeno no debe enterarse del estado), luego cerrado y por último la habilidad. */
    private function guard(Ticket $ticket, User $actor, string $ability): void
    {
        Gate::forUser($actor)->authorize('view', $ticket);

        if ($ticket->isClosed()) {
            throw new \DomainException('Este ticket está cerrado.');
        }

        Gate::forUser($actor)->authorize($ability, $ticket);
    }

    /** Relee el ticket con la fila bloqueada y repite la autorización: pudo cambiar mientras tanto. */
    private function lock(Ticket $ticket, User $actor, string $ability): Ticket
    {
        $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());
        $this->guard($locked, $actor, $ability);

        return $locked;
    }
}
