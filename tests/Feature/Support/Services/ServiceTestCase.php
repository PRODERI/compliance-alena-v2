<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\SupportPermission;
use App\Enums\Support\TicketStatus;
use App\Models\Support\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SupportTestCase;

/** Base de las pruebas de servicios: disco falso y ayudantes para armar tickets y usuarios. */
abstract class ServiceTestCase extends SupportTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    /**
     * Ticket del solicitante con el estado/campos indicados (se escriben con forceFill, como los servicios).
     *
     * @param  array<mixed>  $state
     */
    protected function makeTicket(User $requester, array $state = []): Ticket
    {
        $ticket = new Ticket([
            'requester_id' => $requester->id,
            'category_id' => $this->category->id,
            'subject' => 'No carga la pantalla',
            'description' => 'Descripción suficientemente larga para el ticket de prueba',
        ]);
        $ticket->forceFill(array_merge([
            'status' => TicketStatus::Open,
            'last_activity_at' => now(),
        ], $state))->save();
        $ticket->forceFill(['code' => 'TCK-'.str_pad((string) $ticket->id, 6, '0', STR_PAD_LEFT)])->save();

        return $ticket->fresh();
    }

    protected function makeAgent(string ...$extraPermissions): User
    {
        return $this->withPermissions($this->makeUser(), array_merge([SupportPermission::AGENT], $extraPermissions));
    }

    protected function makeManager(): User
    {
        return $this->withPermissions($this->makeUser(), [SupportPermission::AGENT, SupportPermission::MANAGE]);
    }
}
