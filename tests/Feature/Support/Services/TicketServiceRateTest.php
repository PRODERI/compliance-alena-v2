<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\TicketStatus;
use App\Models\Support\AttentionLog;
use App\Models\Support\Event;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Pruebas adversariales de TicketService::rate(), escritas desde la especificación. */
class TicketServiceRateTest extends ServiceTestCase
{
    private function svc(): TicketService
    {
        return app(TicketService::class);
    }

    /** @param  array<mixed>  $state */
    private function resolved(User $client, array $state = []): Ticket
    {
        return $this->makeTicket($client, array_merge([
            'status' => TicketStatus::Resolved,
            'resolved_at' => now()->subHour(),
            'closes_at' => now()->addDays(2),
        ], $state));
    }

    /** @param  array<mixed>  $attrs */
    private function log(Ticket $ticket, array $attrs = []): AttentionLog
    {
        return AttentionLog::create(array_merge([
            'ticket_id' => $ticket->id,
            'category_id' => $this->category->id,
            'resolved_at' => now(),
        ], $attrs));
    }

    public function test_solicitante_califica_ticket_resuelto(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);

        $this->svc()->rate($ticket, $client, 5, 'Excelente');

        $fresh = $ticket->fresh();
        $this->assertSame(5, (int) $fresh->rating);
        $this->assertSame('Excelente', $fresh->rating_comment);
        $event = Event::where('type', 'rated')->sole();
        $this->assertSame($client->id, $event->actor_id);
        $this->assertSame('5', (string) $event->to_value);
    }

    public function test_sin_comentario_guarda_null(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);

        $this->svc()->rate($ticket, $client, 3);

        $this->assertNull($ticket->fresh()->rating_comment);
    }

    public function test_comentario_vacio_o_solo_espacios_se_guarda_null(): void
    {
        $client = $this->makeUser();
        foreach (['', '   ', "\n\t "] as $comment) {
            $ticket = $this->resolved($client);
            $this->svc()->rate($ticket, $client, 4, $comment);
            $this->assertNull($ticket->fresh()->rating_comment, json_encode($comment));
        }
    }

    public function test_comentario_se_recorta(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);

        $this->svc()->rate($ticket, $client, 4, "  gracias \n");

        $this->assertSame('gracias', $ticket->fresh()->rating_comment);
    }

    public function test_limite_de_2000_caracteres_en_el_comentario(): void
    {
        $client = $this->makeUser();
        $ok = $this->resolved($client);
        $this->svc()->rate($ok, $client, 4, str_repeat('a', 2000));
        $this->assertSame(2000, strlen($ok->fresh()->rating_comment));

        $bad = $this->resolved($client);
        try {
            $this->svc()->rate($bad, $client, 4, str_repeat('a', 2001));
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException) {
            $this->assertNull($bad->fresh()->rating);
            $this->assertSame(0, Event::where('ticket_id', $bad->id)->where('type', 'rated')->count());
        }
    }

    public function test_el_limite_del_comentario_se_mide_tras_recortar(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);

        $this->svc()->rate($ticket, $client, 4, '  '.str_repeat('a', 2000).'  ');

        $this->assertSame(2000, strlen($ticket->fresh()->rating_comment));
    }

    public function test_calificaciones_fuera_de_rango_son_rechazadas(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);

        foreach ([0, 6, -1, 100] as $rating) {
            try {
                $this->svc()->rate($ticket, $client, $rating);
                $this->fail("Debió rechazar $rating");
            } catch (\DomainException) {
                // esperado
            }
        }
        $this->assertNull($ticket->fresh()->rating);
        $this->assertSame(0, Event::where('type', 'rated')->count());
    }

    public function test_los_extremos_1_y_5_son_validos(): void
    {
        $client = $this->makeUser();
        foreach ([1, 5] as $rating) {
            $ticket = $this->resolved($client);
            $this->svc()->rate($ticket, $client, $rating);
            $this->assertSame($rating, (int) $ticket->fresh()->rating);
        }
    }

    public function test_ajeno_agente_y_supervisor_no_pueden_calificar(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $ticket = $this->resolved($client, ['assigned_to' => $agent->id]);

        foreach ([$this->makeUser(), $agent, $this->makeManager()] as $actor) {
            try {
                $this->svc()->rate($ticket, $actor, 5);
                $this->fail('Debió lanzar AuthorizationException');
            } catch (AuthorizationException) {
                // esperado
            }
        }
        $this->assertNull($ticket->fresh()->rating);
        $this->assertSame(0, Event::where('type', 'rated')->count());
    }

    public function test_no_se_califica_fuera_de_resolved(): void
    {
        $client = $this->makeUser();

        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress, TicketStatus::WaitingCustomer, TicketStatus::Closed] as $status) {
            $ticket = $this->makeTicket($client, ['status' => $status]);
            try {
                $this->svc()->rate($ticket, $client, 5);
                $this->fail("Debió rechazar estado {$status->value}");
            } catch (AuthorizationException) {
                $this->assertNull($ticket->fresh()->rating);
            }
        }
    }

    public function test_segunda_calificacion_es_rechazada_y_no_cambia_nada(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);
        $this->svc()->rate($ticket, $client, 5, 'bien');

        try {
            $this->svc()->rate($ticket->fresh(), $client, 1, 'mal');
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $fresh = $ticket->fresh();
            $this->assertSame(5, (int) $fresh->rating);
            $this->assertSame('bien', $fresh->rating_comment);
            $this->assertSame(1, Event::where('type', 'rated')->count());
        }
    }

    public function test_segunda_calificacion_con_copia_obsoleta_lanza_domain_exception(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);
        $stale = $ticket->fresh();
        $this->svc()->rate($ticket, $client, 5, 'bien');

        try {
            $this->svc()->rate($stale, $client, 1, 'mal');
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame('Este ticket ya no se puede calificar.', $e->getMessage());
            $this->assertSame(5, (int) $ticket->fresh()->rating);
            $this->assertSame(1, Event::where('type', 'rated')->count());
        }
    }

    public function test_ticket_que_dejo_de_estar_resuelto_entre_autorizacion_y_update(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);
        $log = $this->log($ticket);
        $stale = $ticket->fresh();

        DB::table('support_tickets')->where('id', $ticket->id)->update(['status' => 'closed', 'closed_at' => now()]);

        try {
            $this->svc()->rate($stale, $client, 5, 'tarde');
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame('Este ticket ya no se puede calificar.', $e->getMessage());
            $fresh = $ticket->fresh();
            $this->assertNull($fresh->rating);
            $this->assertNull($fresh->rating_comment);
            $this->assertSame(0, Event::where('type', 'rated')->count());
            $this->assertNull($log->fresh()->rating);
        }
    }

    public function test_ticket_reabierto_entre_autorizacion_y_update_no_se_califica(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);
        $stale = $ticket->fresh();

        DB::table('support_tickets')->where('id', $ticket->id)->update(['status' => 'open', 'resolved_at' => null]);

        $this->expectException(\DomainException::class);
        $this->svc()->rate($stale, $client, 5);
    }

    public function test_actualiza_solo_la_fila_mas_reciente_del_attention_log(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);
        $old = $this->log($ticket, ['resolved_at' => now()->subDays(3), 'created_at' => now()->subDays(3)]);
        $new = $this->log($ticket, ['resolved_at' => now(), 'created_at' => now()]);
        $otherTicket = $this->resolved($client);
        $otherLog = $this->log($otherTicket);

        $this->svc()->rate($ticket, $client, 4);

        $this->assertNull($old->fresh()->rating);
        $this->assertSame(4, (int) $new->fresh()->rating);
        $this->assertNull($otherLog->fresh()->rating);
    }

    public function test_una_sola_fila_en_attention_log_se_actualiza(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);
        $log = $this->log($ticket);

        $this->svc()->rate($ticket, $client, 2);

        $this->assertSame(2, (int) $log->fresh()->rating);
    }

    public function test_sin_filas_en_attention_log_no_falla(): void
    {
        $client = $this->makeUser();
        $ticket = $this->resolved($client);

        $this->svc()->rate($ticket, $client, 3);

        $this->assertSame(3, (int) $ticket->fresh()->rating);
        $this->assertSame(0, AttentionLog::count());
    }
}
