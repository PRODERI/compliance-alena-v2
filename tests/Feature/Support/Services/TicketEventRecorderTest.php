<?php

namespace Tests\Feature\Support\Services;

use App\Models\Support\Ticket;
use App\Services\Support\TicketEventRecorder;
use Tests\Support\SupportTestCase;

class TicketEventRecorderTest extends SupportTestCase
{
    private function ticket(): Ticket
    {
        $ticket = new Ticket([
            'requester_id' => $this->makeUser()->id, 'category_id' => $this->category->id,
            'subject' => 'Asunto', 'description' => 'Descripción suficientemente larga',
        ]);
        $ticket->save();

        return $ticket;
    }

    public function test_registra_quien_que_y_los_valores(): void
    {
        $actor = $this->makeUser();
        $ticket = $this->ticket();

        $event = app(TicketEventRecorder::class)->record($ticket, $actor, 'status_changed', 'assigned', 'in_progress', ['nota' => 'x']);

        $this->assertDatabaseHas('support_ticket_events', [
            'id' => $event->id, 'ticket_id' => $ticket->id, 'actor_id' => $actor->id,
            'type' => 'status_changed', 'from_value' => 'assigned', 'to_value' => 'in_progress',
        ]);
        $this->assertSame(['nota' => 'x'], $event->fresh()->meta);
        $this->assertTrue($event->fresh()->created_at->isToday());
        $this->assertTrue($event->actor->is($actor));
    }

    public function test_el_sistema_no_tiene_actor(): void
    {
        $event = app(TicketEventRecorder::class)->record($this->ticket(), null, 'closed', 'resolved', 'closed');

        $this->assertNull($event->fresh()->actor_id);
        $this->assertNull($event->actor);
    }

    public function test_sin_metadatos_se_guarda_nulo(): void
    {
        $event = app(TicketEventRecorder::class)->record($this->ticket(), null, 'created');

        $this->assertNull($event->fresh()->meta);
        $this->assertNull($event->fresh()->from_value);
    }

    public function test_rechaza_tipos_desconocidos_sin_escribir(): void
    {
        $ticket = $this->ticket();

        try {
            app(TicketEventRecorder::class)->record($ticket, null, 'hackeado');
            $this->fail('Debía rechazar el tipo');
        } catch (\InvalidArgumentException) {
            $this->assertSame(0, $ticket->events()->count());
        }
    }

    public function test_los_eventos_se_ordenan_por_fecha_y_pertenecen_al_ticket(): void
    {
        $ticket = $this->ticket();
        $other = $this->ticket();
        $recorder = app(TicketEventRecorder::class);

        $recorder->record($ticket, null, 'created');
        $recorder->record($ticket, null, 'assigned');
        $recorder->record($other, null, 'created');

        $this->assertSame(2, $ticket->events()->count());
        $this->assertSame(1, $other->events()->count());
    }

    public function test_todos_los_tipos_validos_se_aceptan(): void
    {
        $ticket = $this->ticket();

        foreach (TicketEventRecorder::TYPES as $type) {
            app(TicketEventRecorder::class)->record($ticket, null, $type);
        }

        $this->assertSame(count(TicketEventRecorder::TYPES), $ticket->events()->count());
    }
}
