<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Ticket;
use App\Services\Support\TicketService;

/** Humo mínimo del servicio (las pruebas completas están en TicketService*Test). */
class TicketServiceSmokeTest extends ServiceTestCase
{
    public function test_crea_un_ticket_y_el_cliente_puede_responder(): void
    {
        $client = $this->makeUser();

        $ticket = app(TicketService::class)->create($client, [
            'category_id' => $this->category->id,
            'subject' => 'No carga la pantalla',
            'description' => 'Al entrar a solicitudes queda en blanco desde la mañana',
            'extra_data' => ['screen' => 'Solicitudes'],
        ]);

        $this->assertSame('TCK-'.str_pad((string) $ticket->id, 6, '0', STR_PAD_LEFT), $ticket->code);
        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->priority);
        $this->assertNotNull($ticket->first_response_due_at);

        $message = app(TicketService::class)->reply($ticket, $client, 'Sigue igual');

        $this->assertSame('Sigue igual', $message->body);
        $this->assertSame(1, Ticket::count());
    }
}
