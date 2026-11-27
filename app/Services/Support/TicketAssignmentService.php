<?php

namespace App\Services\Support;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\TicketPolicy;
use App\Services\Support\Concerns\NotifiesAfterCommit;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Asignación de tickets: tomar uno sin asignar, reasignar (supervisor) y liberar los
 * tickets cuyo agente perdió el permiso. La toma es atómica: solo un agente gana.
 */
class TicketAssignmentService
{
    use NotifiesAfterCommit;

    private const CHUNK = 200;

    public function __construct(
        private readonly TicketEventRecorder $events,
        private readonly TicketNotificationService $notifications,
    ) {}

    public function selfAssign(Ticket $ticket, User $actor): Ticket
    {
        Gate::forUser($actor)->authorize('selfAssign', $ticket);

        return DB::transaction(function () use ($ticket, $actor) {
            $updated = Ticket::query()
                ->whereKey($ticket->getKey())
                ->whereNull('assigned_to')
                ->whereIn('status', $this->activeValues())
                ->update($this->assignmentColumns($actor));

            if ($updated === 0) {
                throw new \DomainException('Este ticket ya fue tomado por otro agente.');
            }

            $fresh = $ticket->fresh('agent');
            $this->events->record($fresh, $actor, 'assigned', null, (string) $actor->getKey());
            $this->notify(fn ($n) => $n->ticketAssigned($fresh));

            return $fresh;
        });
    }

    public function assign(Ticket $ticket, User $agent, User $actor): Ticket
    {
        Gate::forUser($actor)->authorize('assign', $ticket);

        return DB::transaction(function () use ($ticket, $agent, $actor) {
            $locked = Ticket::query()->lockForUpdate()->findOrFail($ticket->getKey());

            // Se repite con la fila bloqueada: el ticket pudo cerrarse mientras tanto.
            Gate::forUser($actor)->authorize('assign', $locked);

            if (! User::query()->whereKey($agent->getKey())->exists()
                || ! TicketPolicy::isAgent($agent)
                || $locked->isRequester($agent)) {
                throw new \DomainException('El usuario elegido no puede atender este ticket.');
            }

            if (! in_array($locked->status, TicketStatus::active(), true)) {
                throw new \DomainException('Solo se pueden asignar tickets en atención.');
            }

            if ((string) $locked->assigned_to === (string) $agent->getKey()) {
                throw new \DomainException('El ticket ya está asignado a ese agente.');
            }

            $previous = $locked->assigned_to;

            $locked->forceFill($this->assignmentColumns($agent, false) + [
                'status' => $locked->status === TicketStatus::Open ? TicketStatus::Assigned : $locked->status,
            ])->save();

            $fresh = $locked->fresh('agent');
            $this->events->record($fresh, $actor, 'assigned', $previous === null ? null : (string) $previous, (string) $agent->getKey());
            $this->notify(fn ($n) => $n->ticketAssigned($fresh));

            return $fresh;
        });
    }

    /**
     * Libera los tickets en atención cuyo agente ya no tiene permiso de soporte.
     *
     * @return int cantidad de tickets liberados
     */
    public function releaseOrphans(): int
    {
        /** @var array<string, bool> $isAgent */
        $isAgent = [];
        /** @var EloquentCollection<int, Ticket> $released */
        $released = new EloquentCollection;

        DB::transaction(function () use (&$isAgent, $released) {
            Ticket::query()
                ->whereNotNull('assigned_to')
                ->whereIn('status', $this->activeValues())
                ->chunkById(self::CHUNK, function ($tickets) use (&$isAgent, $released) {
                    $missing = $tickets->pluck('assigned_to')->unique()->reject(fn ($id) => isset($isAgent[$id]));
                    foreach (User::query()->whereKey($missing->all())->get() as $user) {
                        $isAgent[$user->getKey()] = TicketPolicy::isAgent($user);
                    }

                    foreach ($tickets as $ticket) {
                        $agentId = (string) $ticket->assigned_to;
                        if ($isAgent[$agentId] ?? false) {
                            continue;
                        }

                        // Condicionado al agente leído: si lo reasignaron entre tanto, no se toca.
                        $updated = Ticket::query()
                            ->whereKey($ticket->getKey())
                            ->where('assigned_to', $agentId)
                            ->whereIn('status', $this->activeValues())
                            ->update([
                                'assigned_to' => null,
                                'status' => TicketStatus::Open->value,
                                'unassigned_alert_sent_at' => null,
                                'escalated_at' => null,
                                'last_activity_at' => now(),
                            ]);

                        if ($updated === 0) {
                            continue;
                        }

                        $this->events->record($ticket, null, 'unassigned', $agentId, null, ['reason' => 'permission_removed']);
                        $released->push($ticket->fresh());
                    }
                });

            if ($released->isNotEmpty()) {
                $this->notify(fn ($n) => $n->ticketsOrphaned($released));
            }
        });

        return $released->count();
    }

    /** @return array<string, mixed> */
    private function assignmentColumns(User $agent, bool $withStatus = true): array
    {
        $columns = ['assigned_to' => $agent->getKey(), 'last_activity_at' => now()];

        if ($withStatus) {
            $columns['status'] = DB::raw("CASE WHEN status = 'open' THEN 'assigned' ELSE status END");
        }

        return $columns;
    }

    /** @return array<int, string> */
    private function activeValues(): array
    {
        return array_map(fn (TicketStatus $s) => $s->value, TicketStatus::active());
    }
}
