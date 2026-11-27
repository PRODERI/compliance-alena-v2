<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\CloseReason;
use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Models\Support\AttentionLog;
use App\Models\Support\Event;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketEventRecorder;
use App\Services\Support\TicketNotificationService;
use App\Services\Support\TicketWorkflowService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/** Pruebas de TicketWorkflowService: estado, prioridad, resolución, cierre manual, reapertura y cierre automático. */
class TicketWorkflowServiceTest extends ServiceTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function svc(): TicketWorkflowService
    {
        return app(TicketWorkflowService::class);
    }

    private function notif(): MockInterface
    {
        return $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldIgnoreMissing());
    }

    /** Espera una sola llamada a `$method` y anota el nivel de transacción en que ocurrió. */
    private function expectAfterCommit(string $method, ?int &$level): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use ($method, &$level) {
            $m->shouldIgnoreMissing();
            $m->shouldReceive($method)->once()->andReturnUsing(function () use (&$level) {
                $level = DB::transactionLevel();
            });
        });
    }

    private function failingNotifications(): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldReceive('statusChanged', 'ticketResolved', 'ticketClosed', 'ticketReopened', 'tooManyReopens')
                ->andThrow(new \RuntimeException('SMTP caído'));
        });
    }

    /**
     * @param  array<mixed>  $state
     *
     * @param-out User  $agent
     * @param-out User  $client
     */
    private function assigned(array $state = [], ?User &$agent = null, ?User &$client = null): Ticket
    {
        $client ??= $this->makeUser();
        $agent ??= $this->makeAgent();

        return $this->makeTicket($client, array_merge(['status' => TicketStatus::Assigned, 'assigned_to' => $agent->id], $state));
    }

    /** @return Collection<int, mixed> */
    private function events(Ticket $t, string $type): Collection
    {
        return Event::where('ticket_id', $t->id)->where('type', $type)->get();
    }

    private function assertUntouched(Ticket $before): void
    {
        $this->assertEquals($before->fresh()->getAttributes(), $before->getAttributes());
        $this->assertSame(0, Event::where('ticket_id', $before->id)->count());
    }

    // ---------------------------------------------------------------- setStatus

    public function test_set_status_transiciones_manuales_permitidas(): void
    {
        $notif = $this->notif();
        $notif->shouldReceive('statusChanged')->times(4);

        $cases = [
            [TicketStatus::Assigned, TicketStatus::InProgress],
            [TicketStatus::Assigned, TicketStatus::WaitingCustomer],
            [TicketStatus::InProgress, TicketStatus::WaitingCustomer],
            [TicketStatus::WaitingCustomer, TicketStatus::InProgress],
        ];

        foreach ($cases as [$from, $to]) {
            $agent = $this->makeAgent();
            $ticket = $this->assigned(['status' => $from, 'last_activity_at' => now()->subDay()], $agent);

            $result = $this->svc()->setStatus($ticket, $to, $agent);

            $this->assertSame($to, $result->status);
            $this->assertSame($to, $ticket->fresh()->status);
            $this->assertTrue($ticket->fresh()->last_activity_at->gt(now()->subMinute()));
            $event = $this->events($ticket, 'status_changed')->sole();
            $this->assertSame([$from->value, $to->value, $agent->id], [$event->from_value, $event->to_value, $event->actor_id]);
        }
    }

    public function test_set_status_rechaza_el_resto_de_la_matriz(): void
    {
        $this->notif()->shouldNotReceive('statusChanged');
        $manager = $this->makeManager();
        $allowed = [
            'assigned>in_progress', 'assigned>waiting_customer', 'in_progress>waiting_customer', 'waiting_customer>in_progress',
        ];

        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress, TicketStatus::WaitingCustomer, TicketStatus::Resolved] as $from) {
            foreach (TicketStatus::cases() as $to) {
                if (in_array($from->value.'>'.$to->value, $allowed, true)) {
                    continue;
                }
                $ticket = $this->makeTicket($this->makeUser(), ['status' => $from, 'assigned_to' => $manager->id]);

                try {
                    $this->svc()->setStatus($ticket, $to, $manager);
                    $this->fail("Debió rechazar {$from->value} -> {$to->value}");
                } catch (\DomainException $e) {
                    $this->assertSame("No se puede pasar el ticket de «{$from->label()}» a «{$to->label()}» manualmente.", $e->getMessage());
                }
                $this->assertUntouched($ticket);
            }
        }
    }

    public function test_set_status_sobre_ticket_cerrado_lanza_domain_exception(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);

        $this->expectException(\DomainException::class);
        $this->svc()->setStatus($ticket, TicketStatus::InProgress, $manager);
    }

    public function test_set_status_supervisor_no_asignado_puede(): void
    {
        $this->notif();
        $ticket = $this->assigned();

        $this->svc()->setStatus($ticket, TicketStatus::InProgress, $this->makeManager());

        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
    }

    public function test_set_status_notifica_tras_el_commit_con_el_estado_anterior(): void
    {
        $level = null;
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$level, $ticket) {
            $m->shouldReceive('statusChanged')->once()->andReturnUsing(function (Ticket $t, TicketStatus $from) use (&$level, $ticket) {
                $level = DB::transactionLevel();
                $this->assertSame($ticket->id, $t->id);
                $this->assertSame(TicketStatus::Assigned, $from);
            });
        });

        $this->svc()->setStatus($ticket, TicketStatus::InProgress, $agent);

        $this->assertSame(0, $level);
    }

    public function test_set_status_fallo_de_notificacion_no_rompe(): void
    {
        $this->failingNotifications();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        $this->svc()->setStatus($ticket, TicketStatus::InProgress, $agent);

        $this->assertSame(TicketStatus::InProgress, $ticket->fresh()->status);
    }

    // ---------------------------------------------------------------- setPriority

    public function test_set_priority_fija_prioridad_y_recalcula_sla(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-09 09:00:00'));
        $this->notif()->shouldNotReceive('statusChanged');
        $agent = $this->makeAgent();
        $ticket = $this->assigned(['resolution_due_at' => now()->addYear()], $agent);

        $this->svc()->setPriority($ticket, TicketPriority::Urgent, $agent);

        $fresh = $ticket->fresh();
        $this->assertSame(TicketPriority::Urgent, $fresh->priority);
        $this->assertEquals(Carbon::parse('2026-11-09 13:00:00'), $fresh->resolution_due_at);
        $event = $this->events($ticket, 'priority_changed')->sole();
        $this->assertSame([null, 'urgent'], [$event->from_value, $event->to_value]);
    }

    public function test_set_priority_registra_prioridad_anterior(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned(['priority' => TicketPriority::Low], $agent);

        $this->svc()->setPriority($ticket, TicketPriority::High, $agent);

        $event = $this->events($ticket, 'priority_changed')->sole();
        $this->assertSame(['low', 'high'], [$event->from_value, $event->to_value]);
    }

    public function test_set_priority_funciona_en_todos_los_estados_en_atencion(): void
    {
        $this->notif();
        $manager = $this->makeManager();

        foreach (TicketStatus::active() as $status) {
            $ticket = $this->makeTicket($this->makeUser(), ['status' => $status]);
            $this->svc()->setPriority($ticket, TicketPriority::Medium, $manager);
            $this->assertSame(TicketPriority::Medium, $ticket->fresh()->priority);
        }
    }

    public function test_set_priority_rechaza_resuelto_y_cerrado_y_misma_prioridad(): void
    {
        $this->notif();
        $manager = $this->makeManager();

        $resolved = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Resolved, 'closes_at' => now()->addDay()]);
        $closed = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);
        $same = $this->makeTicket($this->makeUser(), ['priority' => TicketPriority::High]);

        foreach ([$resolved, $closed, $same] as $ticket) {
            $before = $ticket->fresh();
            try {
                $this->svc()->setPriority($ticket, $ticket->priority === TicketPriority::High ? TicketPriority::High : TicketPriority::Low, $manager);
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException) {
                $this->assertUntouched($before);
            }
        }
    }

    // ---------------------------------------------------------------- resolve

    public function test_resolve_caso_feliz(): void
    {
        $level = null;
        $this->expectAfterCommit('ticketResolved', $level);
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $ticket = $this->assigned(['status' => TicketStatus::InProgress, 'close_reminder_sent_at' => now()->subHour()], $agent, $client);

        $result = $this->svc()->resolve($ticket, $agent, "  Se reinició el servicio.  \n");

        $this->assertSame(0, $level);
        $this->assertSame($ticket->id, $result->id);
        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Resolved, $fresh->status);
        $this->assertNotNull($fresh->resolved_at);
        $this->assertNull($fresh->close_reminder_sent_at);
        $this->assertNotNull($fresh->first_response_at);
        $this->assertEquals($fresh->resolved_at->copy()->addDays(3)->toDateTimeString(), $fresh->closes_at->toDateTimeString());

        $message = Message::where('ticket_id', $ticket->id)->sole();
        $this->assertSame([$agent->id, 'Se reinició el servicio.', false], [$message->author_id, $message->body, $message->is_internal]);

        $event = $this->events($ticket, 'resolved')->sole();
        $this->assertSame(['in_progress', 'resolved', $agent->id], [$event->from_value, $event->to_value, $event->actor_id]);
        $this->assertSame(['message_id' => $message->id], $event->meta);
    }

    public function test_resolve_respeta_ventana_configurada_y_primera_respuesta_previa(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-09 12:00:00'));
        $this->notif();
        Setting::set('reopen_window_days', 7);
        $agent = $this->makeAgent();
        $first = Carbon::parse('2026-11-09 10:00:00');
        $ticket = $this->assigned(['first_response_at' => $first], $agent);

        $this->svc()->resolve($ticket, $agent, 'Listo');

        $fresh = $ticket->fresh();
        $this->assertEquals($first, $fresh->first_response_at);
        $this->assertEquals(Carbon::parse('2026-11-16 12:00:00'), $fresh->closes_at);
    }

    public function test_resolve_fila_de_atencion_completa_con_minutos_habiles_y_sla_cumplido(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-09 09:00:00'));
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([
            'priority' => TicketPriority::High,
            'first_response_at' => Carbon::parse('2026-11-09 10:00:00'),
            'first_response_due_at' => Carbon::parse('2026-11-09 13:00:00'),
            'resolution_due_at' => Carbon::parse('2026-11-10 12:00:00'),
            'reopened_count' => 2,
        ], $agent);
        Carbon::setTestNow(Carbon::parse('2026-11-10 11:00:00'));

        $this->svc()->resolve($ticket, $agent, 'Solucionado');

        $log = AttentionLog::where('ticket_id', $ticket->id)->sole();
        $this->assertSame($agent->id, $log->agent_id);
        $this->assertSame($this->category->id, $log->category_id);
        $this->assertSame('high', $log->priority);
        $this->assertSame(60, $log->minutes_to_first_response);
        $this->assertSame(720, $log->minutes_to_resolution);
        $this->assertTrue($log->first_response_sla_met);
        $this->assertTrue($log->resolution_sla_met);
        $this->assertSame(2, $log->reopened_count);
        $this->assertNull($log->rating);
        $this->assertEquals(Carbon::parse('2026-11-10 11:00:00'), $log->resolved_at);
    }

    public function test_resolve_sla_incumplido_y_primera_respuesta_por_la_nota(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-09 09:00:00'));
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([
            'first_response_due_at' => Carbon::parse('2026-11-09 10:00:00'),
            'resolution_due_at' => Carbon::parse('2026-11-09 11:00:00'),
        ], $agent);
        Carbon::setTestNow(Carbon::parse('2026-11-09 12:30:00'));

        $this->svc()->resolve($ticket, $agent, 'Solucionado');

        $log = AttentionLog::where('ticket_id', $ticket->id)->sole();
        $this->assertSame(210, $log->minutes_to_first_response);
        $this->assertSame(210, $log->minutes_to_resolution);
        $this->assertFalse($log->first_response_sla_met);
        $this->assertFalse($log->resolution_sla_met);
        $this->assertNull($log->priority);
    }

    public function test_resolve_sla_nulo_sin_fechas_limite(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        $this->svc()->resolve($ticket, $agent, 'Solucionado');

        $log = AttentionLog::where('ticket_id', $ticket->id)->sole();
        $this->assertNull($log->first_response_sla_met);
        $this->assertNull($log->resolution_sla_met);
    }

    public function test_resolve_dos_veces_tras_reapertura_agrega_otra_fila(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        $this->svc()->resolve($ticket, $agent, 'Primera solución');
        $this->svc()->reopen($ticket->fresh(), $manager);
        $this->svc()->resolve($ticket->fresh(), $agent, 'Segunda solución');

        $logs = AttentionLog::where('ticket_id', $ticket->id)->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertSame([0, 1], $logs->pluck('reopened_count')->all());
        $this->assertSame(2, Message::where('ticket_id', $ticket->id)->count());
    }

    public function test_resolve_nota_vacia_o_demasiado_larga_lanza_domain_exception(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        foreach (['', "  \n ", str_repeat('a', 10001)] as $note) {
            try {
                $this->svc()->resolve($ticket, $agent, $note);
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException $e) {
                $this->assertSame('Debes describir la solución antes de resolver el ticket.', $e->getMessage());
            }
        }
        $this->assertSame(0, AttentionLog::count());
        $this->assertSame(0, Message::count());
        $this->svc()->resolve($ticket, $agent, str_repeat('a', 10000));
        $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
    }

    public function test_resolve_sin_asignar_resuelto_o_cerrado_se_rechaza(): void
    {
        $this->notif();
        $manager = $this->makeManager();

        $unassigned = $this->makeTicket($this->makeUser());
        try {
            $this->svc()->resolve($unassigned, $manager, 'Nota');
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame('Asigna el ticket antes de resolverlo.', $e->getMessage());
        }

        foreach ([TicketStatus::Resolved, TicketStatus::Closed] as $status) {
            $ticket = $this->makeTicket($this->makeUser(), ['status' => $status, 'assigned_to' => $manager->id, 'closes_at' => now()->addDay()]);
            try {
                $this->svc()->resolve($ticket, $manager, 'Nota');
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException) {
            }
        }

        $this->assertSame(0, AttentionLog::count());
        $this->assertSame(0, Message::count());
        $this->assertSame(0, Event::count());
    }

    public function test_resolve_fallo_de_notificacion_no_rompe(): void
    {
        $this->failingNotifications();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        $this->svc()->resolve($ticket, $agent, 'Listo');

        $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
    }

    public function test_resolve_es_atomico_si_falla_la_bitacora(): void
    {
        $this->notif()->shouldNotReceive('ticketResolved');
        $this->instance(TicketEventRecorder::class, \Mockery::mock(TicketEventRecorder::class, fn ($m) => $m->shouldReceive('record')->andThrow(new \RuntimeException('boom'))));
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        try {
            $this->svc()->resolve($ticket, $agent, 'Listo');
            $this->fail('Debió propagar');
        } catch (\RuntimeException) {
            $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);
            $this->assertSame(0, Message::count());
            $this->assertSame(0, AttentionLog::count());
        }
    }

    // ---------------------------------------------------------------- closeManually

    public function test_close_manually_spam_por_agente_asignado(): void
    {
        $level = null;
        $this->expectAfterCommit('ticketClosed', $level);
        $agent = $this->makeAgent();
        $ticket = $this->assigned(['status' => TicketStatus::InProgress], $agent);

        $this->svc()->closeManually($ticket, $agent, CloseReason::Spam);

        $this->assertSame(0, $level);
        $fresh = $ticket->fresh();
        $this->assertSame(TicketStatus::Closed, $fresh->status);
        $this->assertSame('spam', $fresh->close_reason);
        $this->assertSame($agent->id, $fresh->closed_by);
        $this->assertNotNull($fresh->closed_at);
        $this->assertNull($fresh->closes_at);
        $event = $this->events($ticket, 'closed')->sole();
        $this->assertSame(['in_progress', 'closed'], [$event->from_value, $event->to_value]);
        $this->assertSame(['reason' => 'spam'], $event->meta);
    }

    public function test_close_manually_duplicado_de_ticket_ajeno_se_rechaza(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $foreign = $this->makeTicket($this->makeUser());
        $ticket = $this->assigned([], $agent);

        $this->expectException(\DomainException::class);
        $this->svc()->closeManually($ticket, $agent, CloseReason::Duplicate, $foreign->id);
    }

    public function test_close_manually_duplicado_guarda_original_y_meta(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);
        $original = $this->makeTicket($ticket->requester);

        $this->svc()->closeManually($ticket, $agent, CloseReason::Duplicate, $original->id);

        $this->assertSame($original->id, $ticket->fresh()->related_ticket_id);
        $this->assertSame(['reason' => 'duplicate', 'duplicate_of' => $original->id], $this->events($ticket, 'closed')->sole()->meta);
    }

    public function test_close_manually_duplicado_invalido(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        foreach ([null, $ticket->id, 99999] as $dup) {
            try {
                $this->svc()->closeManually($ticket, $agent, CloseReason::Duplicate, $dup);
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException $e) {
                $this->assertSame('Indica un ticket original válido.', $e->getMessage());
            }
        }
        $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);
        $this->assertSame(0, Event::count());
    }

    public function test_close_manually_admin_solo_supervisor_y_desde_cualquier_estado(): void
    {
        $this->notif();
        $manager = $this->makeManager();

        foreach ([TicketStatus::Open, TicketStatus::WaitingCustomer, TicketStatus::Resolved] as $status) {
            $ticket = $this->makeTicket($this->makeUser(), ['status' => $status, 'closes_at' => now()->addDay()]);
            $this->svc()->closeManually($ticket, $manager, CloseReason::Admin);
            $fresh = $ticket->fresh();
            $this->assertSame([TicketStatus::Closed, 'admin', null], [$fresh->status, $fresh->close_reason, $fresh->closes_at]);
        }
    }

    public function test_close_manually_agente_asignado_no_puede_admin(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        try {
            $this->svc()->closeManually($ticket, $agent, CloseReason::Admin);
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertUntouched($ticket);
        }
    }

    public function test_close_manually_auto_timeout_y_ya_cerrado_lanzan_domain_exception(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $ticket = $this->assigned();

        try {
            $this->svc()->closeManually($ticket, $manager, CloseReason::AutoTimeout);
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame('El cierre por tiempo lo realiza el sistema automáticamente.', $e->getMessage());
        }

        $closed = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);
        $this->expectException(\DomainException::class);
        $this->svc()->closeManually($closed, $manager, CloseReason::Spam);
    }

    public function test_close_manually_fallo_de_notificacion_no_rompe(): void
    {
        $this->failingNotifications();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);

        $this->svc()->closeManually($ticket, $agent, CloseReason::Spam);

        $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
    }

    // ---------------------------------------------------------------- reopen

    public function test_reopen_por_supervisor_resuelto_y_cerrado(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();

        $resolved = $this->assigned(['status' => TicketStatus::Resolved, 'closes_at' => now()->addDay(), 'resolved_at' => now()], $agent);
        $closed = $this->assigned(['status' => TicketStatus::Closed, 'closed_at' => now(), 'close_reason' => 'spam'], $agent);

        foreach ([$resolved, $closed] as $ticket) {
            $result = $this->svc()->reopen($ticket, $manager);
            $fresh = $ticket->fresh();
            $this->assertSame($ticket->id, $result->id);
            $this->assertSame([TicketStatus::Assigned, $agent->id, 1], [$fresh->status, $fresh->assigned_to, $fresh->reopened_count]);
            $this->assertNull($fresh->closed_at);
            $this->assertSame($manager->id, $this->events($ticket, 'reopened')->sole()->actor_id);
        }
    }

    public function test_reopen_notifica_tras_el_commit(): void
    {
        $level = null;
        $this->expectAfterCommit('ticketReopened', $level);
        $ticket = $this->assigned(['status' => TicketStatus::Resolved, 'closes_at' => now()->addDay()]);

        $this->svc()->reopen($ticket, $this->makeManager());

        $this->assertSame(0, $level);
    }

    public function test_reopen_denegado_a_cliente_agente_y_supervisor_solicitante(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $client = $this->makeUser();
        $ticket = $this->assigned(['status' => TicketStatus::Resolved, 'closes_at' => now()->addDay()], $agent, $client);
        $own = $this->makeTicket($manager, ['status' => TicketStatus::Closed, 'closed_at' => now()]);

        foreach ([[$ticket, $client], [$ticket, $agent], [$ticket, $this->makeUser()], [$own, $manager]] as [$t, $actor]) {
            try {
                $this->svc()->reopen($t, $actor);
                $this->fail('Debió lanzar AuthorizationException');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame(0, Event::count());
    }

    public function test_reopen_de_ticket_en_atencion_se_rechaza(): void
    {
        $this->notif();
        $ticket = $this->assigned();

        $this->expectException(AuthorizationException::class);
        $this->svc()->reopen($ticket, $this->makeManager());
    }

    public function test_reopen_copia_obsoleta_con_ticket_ya_reabierto_se_rechaza(): void
    {
        $this->notif();
        $ticket = $this->assigned(['status' => TicketStatus::Resolved, 'closes_at' => now()->addDay()]);
        $stale = $ticket->fresh();
        DB::table('support_tickets')->where('id', $ticket->id)->update(['status' => 'in_progress']);

        try {
            $this->svc()->reopen($stale, $this->makeManager());
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertSame(0, Event::count());
            $this->assertSame(0, $ticket->fresh()->reopened_count);
        }
    }

    public function test_reopen_fallo_de_notificacion_no_rompe(): void
    {
        $this->failingNotifications();
        $ticket = $this->assigned(['status' => TicketStatus::Closed, 'closed_at' => now()]);

        $this->svc()->reopen($ticket, $this->makeManager());

        $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);
    }

    // ---------------------------------------------------------------- autorización

    /** @return array<string, array{0: \Closure(self, Ticket, User): mixed}> */
    public static function mutators(): array
    {
        return [
            'setStatus' => [fn (self $t, Ticket $k, User $a) => $t->svc()->setStatus($k, TicketStatus::InProgress, $a)],
            'setPriority' => [fn (self $t, Ticket $k, User $a) => $t->svc()->setPriority($k, TicketPriority::High, $a)],
            'resolve' => [fn (self $t, Ticket $k, User $a) => $t->svc()->resolve($k, $a, 'Nota')],
            'closeManually' => [fn (self $t, Ticket $k, User $a) => $t->svc()->closeManually($k, $a, CloseReason::Spam)],
        ];
    }

    #[DataProvider('mutators')]
    public function test_cliente_ajeno_solicitante_y_agente_no_asignado_son_rechazados(\Closure $call): void
    {
        $this->notif();
        $client = $this->makeUser();
        $ticket = $this->assigned([], $assignee, $client);
        $managerOwn = $this->makeManager();
        $own = $this->assigned([], $assignee, $managerOwn);

        foreach ([[$ticket, $this->makeUser()], [$ticket, $client], [$ticket, $this->makeAgent()], [$own, $managerOwn]] as [$t, $actor]) {
            $before = $t->fresh();
            try {
                $call($this, $t, $actor);
                $this->fail('Debió lanzar AuthorizationException');
            } catch (AuthorizationException) {
                $this->assertSame($before->updated_at->toDateTimeString(), $t->fresh()->updated_at->toDateTimeString());
            }
        }
        $this->assertSame(0, Event::count());
        $this->assertSame(0, Message::count());
        $this->assertSame(0, AttentionLog::count());
    }

    #[DataProvider('mutators')]
    public function test_copia_obsoleta_reasignada_se_rechaza_sin_escribir(\Closure $call): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $other = $this->makeAgent();
        $ticket = $this->assigned([], $agent);
        $stale = $ticket->fresh();
        DB::table('support_tickets')->where('id', $ticket->id)->update(['assigned_to' => $other->id]);

        try {
            $call($this, $stale, $agent);
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertSame($other->id, $ticket->fresh()->assigned_to);
            $this->assertSame(TicketStatus::Assigned, $ticket->fresh()->status);
            $this->assertSame(0, Event::count());
            $this->assertSame(0, Message::count());
            $this->assertSame(0, AttentionLog::count());
        }
    }

    #[DataProvider('mutators')]
    public function test_copia_obsoleta_cerrada_se_rechaza_sin_escribir(\Closure $call): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->assigned([], $agent);
        $stale = $ticket->fresh();
        DB::table('support_tickets')->where('id', $ticket->id)->update(['status' => 'closed', 'closed_at' => now()]);

        try {
            $call($this, $stale, $agent);
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException) {
            $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
            $this->assertNull($ticket->fresh()->close_reason);
            $this->assertSame(0, Event::count());
            $this->assertSame(0, Message::count());
            $this->assertSame(0, AttentionLog::count());
        }
    }

    // ---------------------------------------------------------------- closeExpired

    /** @param  array<mixed>  $state */
    private function expired(array $state = []): Ticket
    {
        return $this->makeTicket($this->makeUser(), array_merge([
            'status' => TicketStatus::Resolved,
            'resolved_at' => now()->subDays(4),
            'closes_at' => now()->subMinute(),
        ], $state));
    }

    public function test_close_expired_cierra_solo_los_vencidos(): void
    {
        $closed = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$closed) {
            $m->shouldIgnoreMissing();
            $m->shouldReceive('ticketClosed')->times(2)->andReturnUsing(function (Ticket $t) use (&$closed) {
                $closed[] = [$t->id, DB::transactionLevel()];
            });
        });
        $a = $this->expired();
        $b = $this->expired(['closes_at' => now()->subDays(2)]);
        $future = $this->expired(['closes_at' => now()->addHour()]);
        $open = $this->makeTicket($this->makeUser(), ['closes_at' => now()->subHour()]);
        $already = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()->subDay(), 'close_reason' => 'spam', 'closed_by' => $this->makeAgent()->id]);

        $this->assertSame(2, $this->svc()->closeExpired());

        foreach ([$a, $b] as $t) {
            $fresh = $t->fresh();
            $this->assertSame(TicketStatus::Closed, $fresh->status);
            $this->assertSame('auto_timeout', $fresh->close_reason);
            $this->assertNull($fresh->closed_by);
            $this->assertNull($fresh->closes_at);
            $this->assertNotNull($fresh->closed_at);
            $event = $this->events($t, 'closed')->sole();
            $this->assertSame([null, 'resolved', 'closed', ['reason' => 'auto_timeout']], [$event->actor_id, $event->from_value, $event->to_value, $event->meta]);
        }
        $this->assertEqualsCanonicalizing([[$a->id, 0], [$b->id, 0]], $closed);
        $this->assertSame(TicketStatus::Resolved, $future->fresh()->status);
        $this->assertNotNull($future->fresh()->closes_at);
        $this->assertSame(TicketStatus::Open, $open->fresh()->status);
        $this->assertSame('spam', $already->fresh()->close_reason);
        $this->assertSame(0, Event::where('ticket_id', $already->id)->count());
    }

    public function test_close_expired_es_idempotente(): void
    {
        $this->notif();
        $t = $this->expired();

        $this->assertSame(1, $this->svc()->closeExpired());
        $this->assertSame(0, $this->svc()->closeExpired());
        $this->assertSame(1, $this->events($t, 'closed')->count());
    }

    public function test_close_expired_sin_candidatos_devuelve_cero(): void
    {
        $this->notif();

        $this->assertSame(0, $this->svc()->closeExpired());
    }

    public function test_close_expired_procesa_mas_de_un_bloque(): void
    {
        $this->notif();
        $now = now();
        $rows = [];
        for ($i = 0; $i < 150; $i++) {
            $rows[] = [
                'requester_id' => $this->makeUser()->id, 'category_id' => $this->category->id, 'subject' => 'x', 'description' => 'x',
                'status' => 'resolved', 'closes_at' => $now->copy()->subHour(), 'last_activity_at' => $now, 'created_at' => $now, 'updated_at' => $now,
            ];
        }
        DB::table('support_tickets')->insert($rows);

        $this->assertSame(150, $this->svc()->closeExpired());
        $this->assertSame(0, Ticket::where('status', 'resolved')->count());
    }

    public function test_close_expired_carrera_con_reapertura_omite_los_que_ya_no_cumplen(): void
    {
        $this->notif();
        $a = $this->expired();
        $b = $this->expired();
        $c = $this->expired();
        $done = false;

        // Entre la lectura del bloque y el cierre, el cliente reabre el ticket B.
        Ticket::retrieved(function (Ticket $loaded) use (&$done, $a, $b) {
            if (! $done && $loaded->id === $a->id) {
                $done = true;
                DB::table('support_tickets')->where('id', $b->id)->update(['status' => 'open', 'closes_at' => null, 'resolved_at' => null]);
            }
        });

        $this->assertSame(2, $this->svc()->closeExpired());

        $this->assertSame(TicketStatus::Closed, $a->fresh()->status);
        $this->assertSame(TicketStatus::Open, $b->fresh()->status);
        $this->assertNull($b->fresh()->close_reason);
        $this->assertSame(0, Event::where('ticket_id', $b->id)->count());
        $this->assertSame(TicketStatus::Closed, $c->fresh()->status);
    }

    public function test_close_expired_fallo_de_notificacion_no_rompe_ni_frena(): void
    {
        $this->failingNotifications();
        $a = $this->expired();
        $b = $this->expired();

        $this->assertSame(2, $this->svc()->closeExpired());

        $this->assertSame(TicketStatus::Closed, $a->fresh()->status);
        $this->assertSame(TicketStatus::Closed, $b->fresh()->status);
    }

    public function test_close_expired_un_ticket_con_error_no_detiene_a_los_demas(): void
    {
        $this->notif();
        $a = $this->expired();
        $bad = $this->expired();
        $c = $this->expired();
        $real = new TicketEventRecorder;
        $this->instance(TicketEventRecorder::class, \Mockery::mock(TicketEventRecorder::class, function ($m) use ($real, $bad) {
            $m->shouldReceive('record')->andReturnUsing(function (Ticket $t, ...$args) use ($real, $bad) {
                if ($t->id === $bad->id) {
                    throw new \RuntimeException('falla en un ticket');
                }

                return $real->record($t, ...$args);
            });
        }));

        $this->assertSame(2, $this->svc()->closeExpired());

        $this->assertSame(TicketStatus::Closed, $a->fresh()->status);
        $this->assertSame(TicketStatus::Resolved, $bad->fresh()->status);
        $this->assertNotNull($bad->fresh()->closes_at);
        $this->assertSame(TicketStatus::Closed, $c->fresh()->status);
    }
}
