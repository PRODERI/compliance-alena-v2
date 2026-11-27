<?php

namespace App\Services\Support;

use App\Models\Support\Event;
use App\Models\Support\Ticket;
use App\Models\User;

/** Bitácora del ticket: un registro por cada cambio relevante (quién, qué y cuándo). */
class TicketEventRecorder
{
    public const TYPES = [
        'created', 'assigned', 'unassigned', 'status_changed', 'priority_changed', 'replied',
        'internal_note', 'resolved', 'reopened', 'closed', 'rated', 'escalated', 'reminder_sent',
    ];

    /**
     * `$actor` null = lo hizo el sistema (cierre automático, escalamiento, etc.).
     *
     * @param  array<mixed>  $meta
     */
    public function record(Ticket $ticket, ?User $actor, string $type, ?string $from = null, ?string $to = null, array $meta = []): Event
    {
        if (! in_array($type, self::TYPES, true)) {
            throw new \InvalidArgumentException("Tipo de evento de soporte desconocido: {$type}");
        }

        return Event::create([
            'ticket_id' => $ticket->getKey(),
            'actor_id' => $actor?->getKey(),
            'type' => $type,
            'from_value' => $from,
            'to_value' => $to,
            'meta' => $meta ?: null,
        ]);
    }
}
