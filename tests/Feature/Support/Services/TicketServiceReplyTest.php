<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Attachment;
use App\Models\Support\Event;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketEventRecorder;
use App\Services\Support\TicketNotificationService;
use App\Services\Support\TicketService;
use App\Services\Support\TicketWorkflowService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;

/** Pruebas adversariales de TicketService::reply() y TicketWorkflowService::applyReopen(), escritas desde la especificación. */
class TicketServiceReplyTest extends ServiceTestCase
{
    private const CLEARED = ['resolved_at', 'closes_at', 'closed_at', 'closed_by', 'close_reason', 'close_reminder_sent_at', 'unassigned_alert_sent_at', 'escalated_at'];

    private function svc(): TicketService
    {
        return app(TicketService::class);
    }

    /** Notificaciones permisivas; devuelve el mock para añadir expectativas. */
    private function notif(): MockInterface
    {
        return $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldIgnoreMissing());
    }

    /** @param  array<mixed>  $state */
    private function resolvedTicket(User $client, ?User $agent, array $state = []): Ticket
    {
        return $this->makeTicket($client, array_merge([
            'status' => TicketStatus::Resolved,
            'assigned_to' => $agent?->id,
            'resolved_at' => now()->subDay(),
            'closes_at' => now()->addDays(2),
            'close_reminder_sent_at' => now()->subHour(),
            'unassigned_alert_sent_at' => now()->subHour(),
            'escalated_at' => now()->subHour(),
            'last_activity_at' => now()->subDays(2),
        ], $state));
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, '%PDF-1.4
1 0 obj<<>>endobj
trailer<<>>
%%EOF');
    }

    private function assertNoSideEffects(Ticket $ticket): void
    {
        $this->assertSame(0, Message::where('ticket_id', $ticket->id)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    // ---------------------------------------------------------------- autorización

    public function test_ajeno_recibe_authorization_exception_sin_enterarse_del_estado_cerrado(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);

        $this->expectException(AuthorizationException::class);
        $this->svc()->reply($ticket, $this->makeUser(), 'hola');
    }

    public function test_ajeno_en_ticket_abierto_recibe_authorization_exception(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser());

        try {
            $this->svc()->reply($ticket, $this->makeUser(), 'hola');
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertNoSideEffects($ticket);
        }
    }

    public function test_ticket_cerrado_lanza_domain_exception_para_cliente_agente_y_supervisor(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $ticket = $this->makeTicket($client, ['status' => TicketStatus::Closed, 'closed_at' => now(), 'assigned_to' => $agent->id]);

        foreach ([$client, $agent, $manager] as $actor) {
            try {
                $this->svc()->reply($ticket, $actor, 'hola');
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException $e) {
                $this->assertStringContainsString('cerrado', $e->getMessage());
                $this->assertStringContainsString('Crea un ticket nuevo relacionado', $e->getMessage());
            }
        }
        $this->assertNoSideEffects($ticket);
    }

    public function test_agente_no_asignado_ve_domain_exception_de_cerrado_antes_que_authorization(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);

        $this->expectException(\DomainException::class);
        $this->svc()->reply($ticket, $this->makeAgent(), 'hola');
    }

    public function test_nota_interna_en_ticket_cerrado_lanza_domain_exception_para_agente(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);

        $this->expectException(\DomainException::class);
        $this->svc()->reply($ticket, $this->makeAgent(), 'nota', [], true);
    }

    public function test_agente_no_asignado_no_puede_responder_publicamente(): void
    {
        $this->notif();
        $assigned = $this->makeAgent();
        $other = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $assigned->id]);

        try {
            $this->svc()->reply($ticket, $other, 'hola');
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertNoSideEffects($ticket);
            $this->assertNull($ticket->fresh()->first_response_at);
        }
    }

    public function test_agente_no_puede_responder_publicamente_en_ticket_sin_asignar(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser());

        $this->expectException(AuthorizationException::class);
        $this->svc()->reply($ticket, $this->makeAgent(), 'hola');
    }

    public function test_agente_asignado_y_supervisor_pueden_responder_publicamente(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $agent->id]);

        $m1 = $this->svc()->reply($ticket, $agent, 'uno');
        $m2 = $this->svc()->reply($ticket->fresh(), $manager, 'dos');

        $this->assertFalse($m1->is_internal);
        $this->assertSame($manager->id, $m2->author_id);
        $this->assertSame(2, Message::count());
    }

    public function test_supervisor_responde_en_ticket_sin_asignar_sin_cambiar_estado(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser());

        $this->svc()->reply($ticket, $this->makeManager(), 'hola');

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Open, $fresh->status);
        $this->assertNotNull($fresh->first_response_at);
    }

    public function test_agente_no_crea_notas_internas_en_su_propio_ticket(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($agent, ['status' => TicketStatus::Assigned]);

        try {
            $this->svc()->reply($ticket, $agent, 'nota', [], true);
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertNoSideEffects($ticket);
        }
    }

    public function test_cliente_nunca_crea_notas_internas(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $this->expectException(AuthorizationException::class);
        $this->svc()->reply($ticket, $client, 'nota', [], true);
    }

    public function test_cualquier_agente_crea_nota_interna_asignado_o_no(): void
    {
        $notif = $this->notif();
        $notif->shouldNotReceive('newReply');
        $assigned = $this->makeAgent();
        $other = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $assigned->id]);

        $a = $this->svc()->reply($ticket, $assigned, 'nota a', [], true);
        $b = $this->svc()->reply($ticket->fresh(), $other, 'nota b', [], true);

        $this->assertTrue($a->is_internal);
        $this->assertTrue($b->is_internal);
        $this->assertSame(2, Event::where('type', 'internal_note')->count());
        $this->assertSame(0, Event::where('type', 'replied')->count());
    }

    public function test_nota_interna_en_ticket_sin_asignar_por_agente_cualquiera(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser());

        $m = $this->svc()->reply($ticket, $this->makeAgent(), 'nota', [], true);

        $this->assertTrue($m->is_internal);
    }

    // ---------------------------------------------------------------- cuerpo

    public function test_el_cuerpo_se_recorta(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $m = $this->svc()->reply($ticket, $client, "  \n hola mundo \t ");

        $this->assertSame('hola mundo', $m->body);
        $this->assertSame('hola mundo', Message::first()->body);
    }

    public function test_cuerpo_vacio_o_solo_espacios_es_rechazado(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        foreach (['', '   ', "\n\t "] as $body) {
            try {
                $this->svc()->reply($ticket, $client, $body);
                $this->fail('Debió lanzar DomainException para ['.$body.']');
            } catch (\DomainException) {
                // esperado
            }
        }
        $this->assertSame(0, Message::count());
    }

    public function test_limite_de_10000_caracteres(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $ok = $this->svc()->reply($ticket, $client, str_repeat('a', 10000));
        $this->assertSame(10000, strlen($ok->body));

        try {
            $this->svc()->reply($ticket->fresh(), $client, str_repeat('a', 10001));
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException) {
            $this->assertSame(1, Message::count());
        }
    }

    public function test_el_limite_cuenta_el_cuerpo_ya_recortado(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $m = $this->svc()->reply($ticket, $client, '  '.str_repeat('a', 10000).'  ');

        $this->assertSame(10000, strlen($m->body));
    }

    public function test_ajeno_con_cuerpo_invalido_recibe_authorization_antes_que_validacion(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser());

        $this->expectException(AuthorizationException::class);
        $this->svc()->reply($ticket, $this->makeUser(), '   ');
    }

    // ---------------------------------------------------------------- efectos

    public function test_crea_mensaje_y_evento_replied_con_message_id(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $m = $this->svc()->reply($ticket, $client, 'hola');

        $this->assertSame($client->id, $m->author_id);
        $this->assertSame($ticket->id, $m->ticket_id);
        $this->assertFalse($m->is_internal);
        $event = Event::where('type', 'replied')->sole();
        $this->assertSame($client->id, $event->actor_id);
        $this->assertSame($m->id, $event->meta['message_id']);
    }

    public function test_nota_interna_registra_evento_internal_note_con_message_id(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser());

        $m = $this->svc()->reply($ticket, $this->makeAgent(), 'nota', [], true);

        $event = Event::where('type', 'internal_note')->sole();
        $this->assertSame($m->id, $event->meta['message_id']);
    }

    public function test_respuesta_publica_actualiza_last_activity_at(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client, ['last_activity_at' => now()->subDays(5)]);

        $this->svc()->reply($ticket, $client, 'hola');

        $this->assertTrue($ticket->fresh()->last_activity_at->greaterThan(now()->subMinute()));
    }

    public function test_cliente_responde_en_waiting_customer_pasa_a_in_progress(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($client, ['status' => TicketStatus::WaitingCustomer, 'assigned_to' => $agent->id]);

        $this->svc()->reply($ticket, $client, 'ya lo hice');

        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
        $event = Event::where('type', 'status_changed')->sole();
        $this->assertSame('waiting_customer', $event->from_value);
        $this->assertSame('in_progress', $event->to_value);
    }

    public function test_cliente_no_cambia_otros_estados(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $agent = $this->makeAgent();

        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress] as $status) {
            $ticket = $this->makeTicket($client, ['status' => $status, 'assigned_to' => $agent->id]);
            $this->svc()->reply($ticket, $client, 'hola');
            $this->assertSame($status, $ticket->fresh()->status, $status->value);
        }
        $this->assertSame(0, Event::where('type', 'status_changed')->count());
    }

    public function test_agente_fija_first_response_at_y_pasa_assigned_a_in_progress(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $agent->id]);

        $this->svc()->reply($ticket, $agent, 'revisando');

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::InProgress, $fresh->status);
        $this->assertNotNull($fresh->first_response_at);
        $this->assertTrue($fresh->first_response_at->greaterThan(now()->subMinute()));
        $event = Event::where('type', 'status_changed')->sole();
        $this->assertSame('assigned', $event->from_value);
        $this->assertSame('in_progress', $event->to_value);
    }

    public function test_agente_no_pisa_first_response_at_existente(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $first = now()->subDays(3)->startOfSecond();
        $ticket = $this->makeTicket($this->makeUser(), [
            'status' => TicketStatus::InProgress, 'assigned_to' => $agent->id, 'first_response_at' => $first,
        ]);

        $this->svc()->reply($ticket, $agent, 'otra');

        $this->assertTrue($ticket->fresh()->first_response_at->equalTo($first));
    }

    public function test_nota_interna_no_cuenta_como_primera_respuesta_ni_cambia_estado(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $agent->id]);

        $this->svc()->reply($ticket, $agent, 'nota', [], true);

        $fresh = $ticket->fresh();
        $this->assertNull($fresh->first_response_at);
        $this->assertSame(TicketStatus::Assigned, $fresh->status);
        $this->assertSame(0, Event::where('type', 'status_changed')->count());
    }

    public function test_agente_no_cambia_waiting_customer(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::WaitingCustomer, 'assigned_to' => $agent->id]);

        $this->svc()->reply($ticket, $agent, 'seguimos');

        $this->assertSame(TicketStatus::WaitingCustomer, $ticket->fresh()->status);
    }

    // ---------------------------------------------------------------- adjuntos

    public function test_adjuntos_quedan_ligados_al_mensaje(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $m = $this->svc()->reply($ticket, $client, 'mira', [$this->pdf('a.pdf')]);

        $this->assertSame(1, $m->attachments()->count());
        $att = $m->attachments()->first();
        $this->assertSame($ticket->id, $att->ticket_id);
        $this->assertSame($client->id, $att->uploaded_by);
        Storage::disk('local')->assertExists($att->path);
    }

    public function test_lote_invalido_lanza_domain_exception_sin_mensaje_ni_archivos(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        try {
            $this->svc()->reply($ticket, $client, 'mira', [
                $this->pdf('ok.pdf'),
                UploadedFile::fake()->create('malo.exe', 10, 'application/octet-stream'),
            ]);
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException) {
            $this->assertNoSideEffects($ticket);
            $this->assertSame(0, Event::where('type', 'replied')->count());
        }
    }

    public function test_fallo_posterior_relanza_y_no_deja_mensaje_ni_archivos_huerfanos(): void
    {
        $this->notif();
        $this->mock(TicketEventRecorder::class, function (MockInterface $m) {
            $m->shouldReceive('record')->andThrow(new \RuntimeException('boom'));
        });
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        try {
            $this->svc()->reply($ticket, $client, 'mira', [$this->pdf('a.pdf')]);
            $this->fail('Debió relanzar RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
            $this->assertNoSideEffects($ticket);
            $this->assertSame(0, Attachment::count());
        }
    }

    // ---------------------------------------------------------------- notificaciones

    public function test_respuesta_publica_notifica_new_reply_una_vez_despues_del_commit(): void
    {
        $levels = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$levels) {
            $m->shouldReceive('newReply')->once()->andReturnUsing(function ($t, $msg) use (&$levels) {
                $levels[] = DB::transactionLevel();
                $this->assertInstanceOf(Message::class, $msg);
            });
            $m->shouldNotReceive('ticketReopened', 'tooManyReopens');
        });
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $m = $this->svc()->reply($ticket, $client, 'hola');

        $this->assertSame([0], $levels);
        $this->assertTrue($m->exists);
    }

    public function test_nota_interna_nunca_notifica(): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldNotReceive('newReply', 'ticketReopened', 'tooManyReopens');
        });
        $ticket = $this->makeTicket($this->makeUser());

        $this->svc()->reply($ticket, $this->makeAgent(), 'nota', [], true);

        $this->assertSame(1, Message::count());
    }

    public function test_si_la_notificacion_lanza_excepcion_el_mensaje_queda_creado(): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldReceive('newReply')->andThrow(new \RuntimeException('smtp caído'));
        });
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);

        $m = $this->svc()->reply($ticket, $client, 'hola');

        $this->assertTrue($m->exists);
        $this->assertSame(1, Message::count());
        $this->assertSame(1, Event::where('type', 'replied')->count());
    }

    // ---------------------------------------------------------------- reapertura automática vía reply

    public function test_cliente_reabre_ticket_resuelto_con_agente_vigente(): void
    {
        $levels = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$levels) {
            $m->shouldReceive('ticketReopened')->once()->andReturnUsing(function () use (&$levels) {
                $levels[] = DB::transactionLevel();
            });
            $m->shouldReceive('newReply')->once();
            $m->shouldNotReceive('tooManyReopens');
        });
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $ticket = $this->resolvedTicket($client, $agent, [
            'closed_at' => now()->subHour(), 'closed_by' => $agent->id, 'close_reason' => 'auto_timeout',
        ]);

        $msg = $this->svc()->reply($ticket, $client, 'sigue fallando');

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Assigned, $fresh->status);
        $this->assertSame($agent->id, $fresh->assigned_to);
        $this->assertSame(1, (int) $fresh->reopened_count);
        foreach (self::CLEARED as $f) {
            $this->assertNull($fresh->$f, $f);
        }
        $event = Event::where('type', 'reopened')->sole();
        $this->assertSame(1, (int) $event->meta['reopened_count']);
        $this->assertSame($msg->id, Message::sole()->id);
        $this->assertSame([0], $levels);
        $this->assertTrue($fresh->last_activity_at->greaterThan(now()->subMinute()));
    }

    public function test_reapertura_sin_agente_deja_open_sin_asignar(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->resolvedTicket($client, null);

        $this->svc()->reply($ticket, $client, 'sigue');

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Open, $fresh->status);
        $this->assertNull($fresh->assigned_to);
        $this->assertSame(1, (int) $fresh->reopened_count);
    }

    public function test_reapertura_con_agente_que_perdio_el_permiso_deja_open_sin_asignar(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->resolvedTicket($client, $this->makeUser());

        $this->svc()->reply($ticket, $client, 'sigue');

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Open, $fresh->status);
        $this->assertNull($fresh->assigned_to);
    }

    public function test_reapertura_cuando_el_agente_asignado_es_el_solicitante_deja_open_sin_asignar(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->resolvedTicket($agent, $agent);

        $this->svc()->reply($ticket, $agent, 'sigue');

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Open, $fresh->status);
        $this->assertNull($fresh->assigned_to);
    }

    public function test_reapertura_conserva_agente_con_permiso_manage(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $ticket = $this->resolvedTicket($client, $manager);

        $this->svc()->reply($ticket, $client, 'sigue');

        $this->assertSame($manager->id, $ticket->fresh()->assigned_to);
        $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);
    }

    public function test_plazo_vencido_o_nulo_rechaza_y_no_crea_mensaje(): void
    {
        $notif = $this->notif();
        $notif->shouldNotReceive('newReply', 'ticketReopened');
        $client = $this->makeUser();
        $agent = $this->makeAgent();

        foreach ([now()->subMinute(), null] as $closesAt) {
            $ticket = $this->resolvedTicket($client, $agent, ['closes_at' => $closesAt]);
            try {
                $this->svc()->reply($ticket, $client, 'tarde');
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException $e) {
                $this->assertStringContainsString('El plazo para responder este ticket venció', $e->getMessage());
            }
            $fresh = $ticket->fresh();
            $this->assertSame(TicketStatus::Resolved, $fresh->status);
            $this->assertSame(0, (int) $fresh->reopened_count);
            $this->assertSame(0, Message::where('ticket_id', $ticket->id)->count());
            $this->assertSame(0, Event::where('ticket_id', $ticket->id)->where('type', 'reopened')->count());
        }
    }

    public function test_agente_que_responde_ticket_resuelto_no_lo_reabre(): void
    {
        $notif = $this->notif();
        $notif->shouldNotReceive('ticketReopened');
        $agent = $this->makeAgent();
        $ticket = $this->resolvedTicket($this->makeUser(), $agent);

        $this->svc()->reply($ticket, $agent, 'aclaración');

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Resolved, $fresh->status);
        $this->assertSame(0, (int) $fresh->reopened_count);
        $this->assertNotNull($fresh->closes_at);
        $this->assertSame(0, Event::where('type', 'reopened')->count());
    }

    public function test_nota_interna_en_ticket_resuelto_no_lo_reabre(): void
    {
        $notif = $this->notif();
        $notif->shouldNotReceive('ticketReopened', 'newReply');
        $agent = $this->makeAgent();
        $ticket = $this->resolvedTicket($this->makeUser(), $agent);

        $this->svc()->reply($ticket, $agent, 'nota', [], true);

        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Resolved, $fresh->status);
        $this->assertSame(0, (int) $fresh->reopened_count);
    }

    public function test_demasiadas_reaperturas_notifica_too_many_reopens(): void
    {
        $levels = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$levels) {
            $m->shouldReceive('ticketReopened')->once();
            $m->shouldReceive('newReply')->once();
            $m->shouldReceive('tooManyReopens')->once()->andReturnUsing(function () use (&$levels) {
                $levels[] = DB::transactionLevel();
            });
        });
        $client = $this->makeUser();
        $ticket = $this->resolvedTicket($client, $this->makeAgent(), ['reopened_count' => 3]);

        $this->svc()->reply($ticket, $client, 'otra vez');

        $this->assertSame(4, (int) $ticket->fresh()->reopened_count);
        $this->assertSame([0], $levels);
    }

    public function test_en_el_maximo_exacto_no_notifica_too_many_reopens(): void
    {
        $notif = $this->notif();
        $notif->shouldReceive('ticketReopened')->once();
        $notif->shouldNotReceive('tooManyReopens');
        $client = $this->makeUser();
        $ticket = $this->resolvedTicket($client, $this->makeAgent(), ['reopened_count' => 2]);

        $this->svc()->reply($ticket, $client, 'hola');

        $this->assertSame(3, (int) $ticket->fresh()->reopened_count);
    }

    public function test_max_reopens_configurable(): void
    {
        $notif = $this->notif();
        $notif->shouldReceive('tooManyReopens')->once();
        Setting::set('max_reopens', 1);
        $client = $this->makeUser();
        $ticket = $this->resolvedTicket($client, $this->makeAgent(), ['reopened_count' => 1]);

        $this->svc()->reply($ticket, $client, 'hola');
        $this->assertSame(2, (int) $ticket->fresh()->reopened_count);
    }

    public function test_fallo_de_notificacion_en_reapertura_no_rompe_el_flujo(): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldReceive('ticketReopened')->andThrow(new \RuntimeException('x'));
            $m->shouldReceive('newReply')->andThrow(new \RuntimeException('y'));
            $m->shouldReceive('tooManyReopens')->andThrow(new \RuntimeException('z'));
        });
        $client = $this->makeUser();
        $ticket = $this->resolvedTicket($client, $this->makeAgent(), ['reopened_count' => 5]);

        $this->svc()->reply($ticket, $client, 'hola');

        $this->assertSame(1, Message::count());
        $this->assertSame(6, (int) $ticket->fresh()->reopened_count);
    }

    // ---------------------------------------------------------------- fila bloqueada / copias obsoletas

    public function test_reasignado_entre_la_llamada_y_el_bloqueo_rechaza_al_agente_anterior(): void
    {
        $this->notif();
        $a = $this->makeAgent();
        $b = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $a->id]);
        $stale = $ticket->fresh();

        DB::table('support_tickets')->where('id', $ticket->id)->update(['assigned_to' => $b->id]);

        try {
            $this->svc()->reply($stale, $a, 'sigo yo');
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertSame(0, Message::count());
            $this->assertNull($ticket->fresh()->first_response_at);
            $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);
        }
    }

    public function test_cerrado_entre_la_llamada_y_el_bloqueo_lanza_domain_exception(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client);
        $stale = $ticket->fresh();

        DB::table('support_tickets')->where('id', $ticket->id)->update(['status' => 'closed', 'closed_at' => now()]);

        try {
            $this->svc()->reply($stale, $client, 'hola');
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('cerrado', $e->getMessage());
            $this->assertSame(0, Message::count());
        }
    }

    public function test_resuelto_con_plazo_vencido_tras_copia_obsoleta_se_evalua_con_la_fila_real(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->makeTicket($client, ['status' => TicketStatus::InProgress]);
        $stale = $ticket->fresh();

        DB::table('support_tickets')->where('id', $ticket->id)->update([
            'status' => 'resolved', 'resolved_at' => now()->subDays(9), 'closes_at' => now()->subDay(),
        ]);

        try {
            $this->svc()->reply($stale, $client, 'tarde');
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException) {
            $this->assertSame(0, Message::count());
            $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
        }
    }

    // ---------------------------------------------------------------- applyReopen directo

    private function workflow(): TicketWorkflowService
    {
        return app(TicketWorkflowService::class);
    }

    public function test_apply_reopen_directo_como_sistema_con_agente_vigente(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $ticket = $this->resolvedTicket($client, $agent, ['closed_at' => now(), 'closed_by' => $agent->id, 'close_reason' => 'admin']);

        $result = $this->workflow()->applyReopen($ticket, null);

        $this->assertInstanceOf(Ticket::class, $result);
        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Assigned, $fresh->status);
        $this->assertSame($agent->id, $fresh->assigned_to);
        $this->assertSame(1, (int) $fresh->reopened_count);
        foreach (self::CLEARED as $f) {
            $this->assertNull($fresh->$f, $f);
        }
        $event = Event::where('type', 'reopened')->sole();
        $this->assertNull($event->actor_id);
        $this->assertSame(1, (int) $event->meta['reopened_count']);
    }

    public function test_apply_reopen_directo_con_actor_registra_al_actor(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->resolvedTicket($client, null);

        $this->workflow()->applyReopen($ticket, $client);

        $this->assertSame($client->id, Event::where('type', 'reopened')->sole()->actor_id);
    }

    public function test_apply_reopen_directo_agente_sin_permiso_sin_agente_y_agente_solicitante(): void
    {
        $this->notif();
        $client = $this->makeUser();
        $agentRequester = $this->makeAgent();

        $cases = [
            $this->resolvedTicket($client, $this->makeUser()),
            $this->resolvedTicket($client, null),
            $this->resolvedTicket($agentRequester, $agentRequester),
        ];

        foreach ($cases as $ticket) {
            $this->workflow()->applyReopen($ticket, null);
            $fresh = $ticket->fresh();
            $this->assertSame(TicketStatus::Open, $fresh->status);
            $this->assertNull($fresh->assigned_to);
            $this->assertSame(1, (int) $fresh->reopened_count);
            $this->assertNull($fresh->closes_at);
        }
    }

    public function test_apply_reopen_incrementa_el_contador_acumulado(): void
    {
        $this->notif();
        $ticket = $this->resolvedTicket($this->makeUser(), $this->makeAgent(), ['reopened_count' => 2]);

        $this->workflow()->applyReopen($ticket, null);

        $this->assertSame(3, (int) $ticket->fresh()->reopened_count);
    }
}
