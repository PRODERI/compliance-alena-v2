<?php

namespace App\Services\Support;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Ticket;
use App\Models\User;

/**
 * Contadores de la navegación del equipo (sin asignar / mis tickets), en UNA sola consulta.
 * Misma regla de alcance que el panel y las bandejas: nunca cuenta los tickets que el
 * propio usuario creó. Se registra como "scoped": una instancia por petición.
 */
class TeamInboxCounts
{
    /** @var array<string, array{unassigned: int, mine: int}> */
    private array $cache = [];

    /** @return array{unassigned: int, mine: int} */
    public function for(User $user): array
    {
        $key = (string) $user->getKey();

        return $this->cache[$key] ??= $this->query($user);
    }

    /** @return array{unassigned: int, mine: int} */
    private function query(User $user): array
    {
        $active = array_map(fn (TicketStatus $s) => $s->value, TicketStatus::active());

        $row = Ticket::query()
            ->where('requester_id', '!=', $user->getKey())
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN assigned_to IS NULL AND status != ? THEN 1 ELSE 0 END), 0) AS unassigned_count, '
                .'COALESCE(SUM(CASE WHEN assigned_to = ? AND status IN ('.implode(',', array_fill(0, count($active), '?')).') THEN 1 ELSE 0 END), 0) AS mine_count',
                array_merge([TicketStatus::Closed->value, $user->getKey()], $active)
            )
            ->toBase()
            ->first();

        return [
            'unassigned' => (int) ($row->unassigned_count ?? 0),
            'mine' => (int) ($row->mine_count ?? 0),
        ];
    }
}
