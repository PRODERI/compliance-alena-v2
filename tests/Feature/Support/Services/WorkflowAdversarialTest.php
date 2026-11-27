<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\CloseReason;
use App\Enums\Support\SupportPermission;
use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Models\Role;
use App\Models\Support\AttentionLog;
use App\Models\Support\Event as TicketEvent;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketAssignmentService;
use App\Services\Support\TicketNotificationService;
use App\Services\Support\TicketWorkflowService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Mockery\MockInterface;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pruebas adversariales escritas SOLO desde la especificación del bloque 5.
 * Reloj fijo: miércoles 2026-11-04 10:00 (horario hábil lun-vie 08-18 por defecto).
 */
class WorkflowAdversarialTest extends ServiceTestCase
{
    private MockInterface $notifier;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 11, 4, 10, 0, 0));
        $this->notifier = $this->spy(TicketNotificationService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function wf(): TicketWorkflowService
    {
        return app(TicketWorkflowService::class);
    }

    private function asg(): TicketAssignmentService
    {
        return app(TicketAssignmentService::class);
    }

    /** @param  array<mixed>  $extra */
    private function ticket(User $requester, TicketStatus $status, ?User $agent = null, array $extra = []): Ticket
    {
        return $this->makeTicket($requester, array_merge([
            'status' => $status,
            'assigned_to' => $agent?->id,
        ], $extra));
    }

    /**
     * @return array{0:int,1:int,2:int,3:array} mensajes, eventos, filas de log, fila del ticket
     * @return array<mixed>
     */
    private function snap(Ticket $t): array
    {
        return [
            Message::count(),
            TicketEvent::count(),
            AttentionLog::count(),
            (array) DB::table('support_tickets')->where('id', $t->id)->first(),
        ];
    }

    /** @param  array<mixed>  $before */
    private function assertUntouched(array $before, Ticket $t): void
    {
        $this->assertSame($before, $this->snap($t), 'Una mutación rechazada dejó filas o cambios a medias.');
    }

    /** @param class-string<\Throwable> $class */
    private function assertRejects(string $class, callable $fn, Ticket $t): void
    {
        $before = $this->snap($t);
        try {
            $fn();
            $this->fail("Se esperaba $class y no hubo excepción.");
        } catch (\Throwable $e) {
            if ($e instanceof AssertionFailedError) {
                throw $e;
            }
            $this->assertInstanceOf($class, $e, 'Excepción equivocada: '.get_class($e).' - '.$e->getMessage());
        }
        $this->assertUntouched($before, $t);
    }

    /** Rechazo sin importar si es de autorización o de dominio (la especificación no lo fija). */
    private function assertRejectsAny(callable $fn, Ticket $t): void
    {
        $before = $this->snap($t);
        try {
            $fn();
            $this->fail('Se esperaba un rechazo y no hubo excepción.');
        } catch (AssertionFailedError $e) {
            throw $e;
        } catch (AuthorizationException|\DomainException) {
            $this->addToAssertionCount(1);
        }
        $this->assertUntouched($before, $t);
    }

    private function setCreatedAt(Ticket $t, Carbon $when): void
    {
        DB::table('support_tickets')->where('id', $t->id)->update(['created_at' => $when->toDateTimeString()]);
    }

    private function row(Ticket|int $t): object
    {
        return DB::table('support_tickets')->where('id', $t instanceof Ticket ? $t->id : $t)->first();
    }

    private function lastEvent(Ticket $t, ?string $type = null): ?TicketEvent
    {
        $q = TicketEvent::where('ticket_id', $t->id);
        if ($type) {
            $q->where('type', $type);
        }

        return $q->orderByDesc('id')->first();
    }

    private function revokeAgent(User $user): void
    {
        $user->revokePermissionTo(SupportPermission::AGENT);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // =====================================================================
    // setStatus
    // =====================================================================

    /** @return array<mixed> */
    public static function statusMatrix(): array
    {
        $allowed = [
            'assigned>in_progress', 'assigned>waiting_customer',
            'in_progress>waiting_customer', 'waiting_customer>in_progress',
        ];
        $rows = [];
        foreach (TicketStatus::cases() as $from) {
            foreach (TicketStatus::cases() as $to) {
                $rows["{$from->value} -> {$to->value}"] = [$from, $to, in_array("{$from->value}>{$to->value}", $allowed, true)];
            }
        }

        return $rows;
    }

    #[DataProvider('statusMatrix')]
    public function test_matriz_de_estados_manual_completa(TicketStatus $from, TicketStatus $to, bool $allowed): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $agent = $from === TicketStatus::Open ? null : $this->makeAgent();
        $t = $this->ticket($client, $from, $agent);

        if (! $allowed) {
            $this->assertRejects(\DomainException::class, fn () => $this->wf()->setStatus($t, $to, $manager), $t);
            $this->notifier->shouldNotHaveReceived('statusChanged');

            return;
        }

        $events = TicketEvent::count();
        $this->wf()->setStatus($t, $to, $manager);

        $this->assertSame($to->value, $this->row($t)->status);
        $this->assertSame($events + 1, TicketEvent::count());
        $this->assertSame($manager->id, $this->lastEvent($t)->actor_id);
        $this->notifier->shouldHaveReceived('statusChanged')->once();
    }

    public function test_set_status_solo_agente_asignado_o_supervisor(): void
    {
        $client = $this->makeUser();
        $other = $this->makeUser();
        $assigned = $this->makeAgent();
        $notAssigned = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $assigned);

        foreach ([$client, $other, $notAssigned] as $actor) {
            $this->assertRejects(AuthorizationException::class,
                fn () => $this->wf()->setStatus($t, TicketStatus::InProgress, $actor), $t);
        }

        $this->wf()->setStatus($t, TicketStatus::InProgress, $assigned);
        $this->assertSame('in_progress', $this->row($t)->status);
        $this->assertSame($assigned->id, $this->lastEvent($t)->actor_id);
    }

    public function test_set_status_en_ticket_cerrado_es_domain_para_el_equipo_y_authorization_para_ajenos(): void
    {
        $client = $this->makeUser();
        $stranger = $this->makeUser();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Closed, $agent);

        $this->assertRejects(\DomainException::class, fn () => $this->wf()->setStatus($t, TicketStatus::InProgress, $manager), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->setStatus($t, TicketStatus::InProgress, $agent), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setStatus($t, TicketStatus::InProgress, $stranger), $t);
    }

    public function test_ajeno_sin_acceso_no_se_entera_del_estado(): void
    {
        $client = $this->makeUser();
        $stranger = $this->makeUser();
        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::Resolved, TicketStatus::Closed] as $s) {
            $t = $this->ticket($client, $s);
            $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setStatus($t, TicketStatus::Open, $stranger), $t);
            $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setPriority($t, TicketPriority::High, $stranger), $t);
            $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->resolve($t, $stranger, 'x'), $t);
            $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->closeManually($t, $stranger, CloseReason::Spam, null), $t);
            $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->reopen($t, $stranger), $t);
        }
    }

    public function test_supervisor_que_es_solicitante_no_puede_nada(): void
    {
        $manager = $this->makeManager();
        $other = $this->makeManager();
        $t = $this->ticket($manager, TicketStatus::Assigned, $other, ['priority' => 'low']);
        $r = $this->ticket($manager, TicketStatus::Resolved, $other);
        $c = $this->ticket($manager, TicketStatus::Closed, $other);

        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setStatus($t, TicketStatus::InProgress, $manager), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setPriority($t, TicketPriority::High, $manager), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->resolve($t, $manager, 'nota'), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::Spam, null), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::Admin, null), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->reopen($r, $manager), $r);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->reopen($c, $manager), $c);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->assign($t, $this->makeAgent(), $manager), $t);

        $free = $this->ticket($manager, TicketStatus::Open);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->selfAssign($free, $manager), $free);
    }

    public function test_agente_asignado_que_pierde_el_permiso_entre_llamadas(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        $this->wf()->setStatus($t, TicketStatus::InProgress, $agent);
        $this->revokeAgent($agent);

        $t2 = $t->fresh();
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setStatus($t2, TicketStatus::WaitingCustomer, $agent), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setPriority($t2, TicketPriority::High, $agent), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->resolve($t2, $agent, 'nota'), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->closeManually($t2, $agent, CloseReason::Spam, null), $t);
    }

    // =====================================================================
    // setPriority
    // =====================================================================

    public function test_set_priority_recalcula_vencimiento_con_horas_habiles_desde_ahora(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent, ['resolution_due_at' => Carbon::create(2030, 1, 1, 9)]);

        $this->wf()->setPriority($t, TicketPriority::Urgent, $agent);

        $row = $this->row($t);
        $this->assertSame('urgent', $row->priority);
        // 4 horas hábiles desde mié 10:00 -> mié 14:00
        $this->assertTrue(Carbon::parse($row->resolution_due_at)->equalTo(Carbon::create(2026, 11, 4, 14, 0, 0)), $row->resolution_due_at);

        $ev = $this->lastEvent($t, 'priority_changed');
        $this->assertNotNull($ev);
        $this->assertNull($ev->from_value);
        $this->assertSame('urgent', $ev->to_value);
        $this->assertSame($agent->id, $ev->actor_id);

        // Alta: 24 h hábiles desde mié 10:00 (8 + 10 + 6) -> vie 14:00
        $this->wf()->setPriority($t->fresh(), TicketPriority::High, $agent);
        $row = $this->row($t);
        $this->assertTrue(Carbon::parse($row->resolution_due_at)->equalTo(Carbon::create(2026, 11, 6, 14, 0, 0)), $row->resolution_due_at);
        $ev = $this->lastEvent($t, 'priority_changed');
        $this->assertSame('urgent', $ev->from_value);
        $this->assertSame('high', $ev->to_value);
    }

    public function test_set_priority_misma_prioridad_o_estado_no_activo_es_domain(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();

        $same = $this->ticket($client, TicketStatus::InProgress, $agent, ['priority' => 'medium']);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->setPriority($same, TicketPriority::Medium, $manager), $same);

        foreach ([TicketStatus::Resolved, TicketStatus::Closed] as $s) {
            $t = $this->ticket($client, $s, $agent, ['priority' => 'low']);
            $this->assertRejects(\DomainException::class, fn () => $this->wf()->setPriority($t, TicketPriority::High, $manager), $t);
        }
    }

    public function test_set_priority_agente_no_asignado_y_cliente_rechazados(): void
    {
        $client = $this->makeUser();
        $t = $this->ticket($client, TicketStatus::Assigned, $this->makeAgent());
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setPriority($t, TicketPriority::High, $this->makeAgent()), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->setPriority($t, TicketPriority::High, $client), $t);
    }

    // =====================================================================
    // resolve
    // =====================================================================

    public function test_resolve_camino_feliz_completo(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::InProgress, $agent, [
            'priority' => 'high',
            'first_response_due_at' => '2026-11-04 09:00:00',
            'resolution_due_at' => '2026-11-04 12:00:00',
            'close_reminder_sent_at' => '2026-11-01 10:00:00',
        ]);
        $this->setCreatedAt($t, Carbon::create(2026, 11, 4, 8, 0, 0));

        $this->wf()->resolve($t, $agent, '  Reiniciamos el servicio.  ');

        $row = $this->row($t);
        $this->assertSame('resolved', $row->status);
        $this->assertTrue(Carbon::parse($row->resolved_at)->equalTo(now()));
        $this->assertTrue(Carbon::parse($row->closes_at)->equalTo(now()->addDays(3)));
        $this->assertNull($row->close_reminder_sent_at);
        $this->assertNotNull($row->first_response_at);
        $this->assertTrue(Carbon::parse($row->first_response_at)->equalTo(now()));

        $msg = Message::where('ticket_id', $t->id)->get();
        $this->assertCount(1, $msg);
        $this->assertSame('Reiniciamos el servicio.', $msg[0]->body);
        $this->assertFalse((bool) $msg[0]->is_internal);
        $this->assertSame($agent->id, $msg[0]->author_id);

        $log = AttentionLog::where('ticket_id', $t->id)->get();
        $this->assertCount(1, $log);
        $l = $log[0];
        $this->assertSame($agent->id, $l->agent_id);
        $this->assertSame($this->category->id, (int) $l->category_id);
        $this->assertSame('high', $l->priority);
        $this->assertSame(120, (int) $l->minutes_to_first_response);
        $this->assertSame(120, (int) $l->minutes_to_resolution);
        $this->assertFalse($l->first_response_sla_met);
        $this->assertTrue($l->resolution_sla_met);
        $this->assertSame(0, (int) $l->reopened_count);
        $this->assertNull($l->rating);
        $this->assertTrue($l->resolved_at->equalTo(now()));

        $ev = $this->lastEvent($t, 'resolved');
        $this->assertNotNull($ev);
        $this->assertSame($agent->id, $ev->actor_id);
        $this->notifier->shouldHaveReceived('ticketResolved')->once();
    }

    public function test_resolve_sin_fechas_limite_deja_sla_en_null_y_respeta_primera_respuesta_previa(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent, ['first_response_at' => '2026-11-04 08:30:00']);
        $this->setCreatedAt($t, Carbon::create(2026, 11, 4, 8, 0, 0));

        $this->wf()->resolve($t, $agent, 'Listo');

        $row = $this->row($t);
        $this->assertSame('2026-11-04 08:30:00', Carbon::parse($row->first_response_at)->toDateTimeString());
        $l = AttentionLog::where('ticket_id', $t->id)->first();
        $this->assertSame(30, (int) $l->minutes_to_first_response);
        $this->assertNull($l->first_response_sla_met);
        $this->assertNull($l->resolution_sla_met);
        $this->assertNull($l->priority);
    }

    public function test_resolve_minutos_son_habiles_no_de_reloj(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);
        // viernes 16:00 -> lunes 09:00 = 120 + 60 minutos hábiles
        $this->setCreatedAt($t, Carbon::create(2026, 11, 6, 16, 0, 0));
        Carbon::setTestNow(Carbon::create(2026, 11, 9, 9, 0, 0));

        $this->wf()->resolve($t, $agent, 'Hecho');

        $this->assertSame(180, (int) AttentionLog::where('ticket_id', $t->id)->value('minutes_to_resolution'));
    }

    public function test_resolve_usa_la_ventana_de_reapertura_configurada(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        Setting::set('reopen_window_days', 7);
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        $this->wf()->resolve($t, $agent, 'ok');

        $this->assertTrue(Carbon::parse($this->row($t)->closes_at)->equalTo(now()->addDays(7)));
    }

    public function test_resolve_nota_vacia_o_demasiado_larga(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        foreach (['', '   ', "\n\t "] as $note) {
            $this->assertRejects(\DomainException::class, fn () => $this->wf()->resolve($t, $agent, $note), $t);
        }
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->resolve($t, $agent, str_repeat('a', 10001)), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->resolve($t, $agent, '  '.str_repeat('a', 10001)), $t);

        $this->wf()->resolve($t, $agent, str_repeat('a', 10000));
        $this->assertSame(10000, strlen(Message::where('ticket_id', $t->id)->value('body')));
    }

    public function test_resolve_sin_agente_asignado_es_domain(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Open);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->resolve($t, $manager, 'nota'), $t);
    }

    public function test_resolver_dos_veces_seguidas(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        $this->wf()->resolve($t, $agent, 'primera');
        $copy = $t->fresh();
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->resolve($copy, $manager, 'segunda'), $t);
        // Con la copia obsoleta (todavía "assigned" en memoria) también
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->resolve($t, $agent, 'tercera'), $t);

        $this->assertSame(1, Message::where('ticket_id', $t->id)->count());
        $this->assertSame(1, AttentionLog::where('ticket_id', $t->id)->count());
        $this->assertSame(1, TicketEvent::where('ticket_id', $t->id)->where('type', 'resolved')->count());
    }

    public function test_resolve_en_cerrado_es_domain(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Closed, $agent);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->resolve($t, $manager, 'nota'), $t);
    }

    public function test_resolve_actores_no_autorizados(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->resolve($t, $client, 'nota'), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->resolve($t, $this->makeUser(), 'nota'), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->resolve($t, $this->makeAgent(), 'nota'), $t);
        $this->notifier->shouldNotHaveReceived('ticketResolved');
    }

    public function test_resolve_con_copia_obsoleta_cuyo_agente_cambio(): void
    {
        $client = $this->makeUser();
        $a = $this->makeAgent();
        $b = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $a);
        $stale = Ticket::find($t->id);

        DB::table('support_tickets')->where('id', $t->id)->update(['assigned_to' => $b->id]);

        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->resolve($stale, $a, 'nota'), $t);
        $this->assertSame($b->id, $this->row($t)->assigned_to);
    }

    public function test_resolve_con_copia_obsoleta_de_ticket_cerrado_en_bd(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);
        $stale = Ticket::find($t->id);
        DB::table('support_tickets')->where('id', $t->id)->update(['status' => 'closed']);

        $this->assertRejectsAny(fn () => $this->wf()->resolve($stale, $agent, 'nota'), $t);
        $this->assertSame('closed', $this->row($t)->status);
    }

    public function test_resolve_con_copia_obsoleta_set_status_y_priority(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        $stale = Ticket::find($t->id);
        DB::table('support_tickets')->where('id', $t->id)->update(['status' => 'closed']);
        $this->assertRejectsAny(fn () => $this->wf()->setStatus($stale, TicketStatus::InProgress, $agent), $t);
        $this->assertRejectsAny(fn () => $this->wf()->setPriority($stale, TicketPriority::High, $agent), $t);
        $this->assertSame('closed', $this->row($t)->status);
    }

    public function test_resolve_es_atomico_si_falla_el_registro_de_control(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::InProgress, $agent);
        $before = $this->snap($t);

        Event::listen('eloquent.creating: '.AttentionLog::class, function () {
            throw new \RuntimeException('fallo simulado');
        });

        try {
            $this->wf()->resolve($t, $agent, 'nota');
            $this->fail('Debía propagar la falla.');
        } catch (\RuntimeException $e) {
            $this->assertSame('fallo simulado', $e->getMessage());
        } finally {
            Event::forget('eloquent.creating: '.AttentionLog::class);
        }

        $this->assertUntouched($before, $t);
        $this->notifier->shouldNotHaveReceived('ticketResolved');
    }

    public function test_resolve_es_atomico_si_falla_el_evento(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::InProgress, $agent);
        $before = $this->snap($t);

        Event::listen('eloquent.creating: '.TicketEvent::class, function () {
            throw new \RuntimeException('fallo evento');
        });
        try {
            $this->wf()->resolve($t, $agent, 'nota');
            $this->fail('Debía propagar la falla.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        } finally {
            Event::forget('eloquent.creating: '.TicketEvent::class);
        }

        $this->assertUntouched($before, $t);
        $this->notifier->shouldNotHaveReceived('ticketResolved');
    }

    public function test_nota_con_sql_y_html_se_guarda_como_texto(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);
        $note = "x'); DROP TABLE support_tickets;-- <script>alert(1)</script> <b>hola</b>";

        $this->wf()->resolve($t, $agent, $note);

        $this->assertSame($note, Message::where('ticket_id', $t->id)->value('body'));
        $this->assertSame(1, Ticket::count());
    }

    public function test_segunda_resolucion_tras_reapertura_agrega_otra_fila_sin_tocar_la_primera(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent, ['priority' => 'low']);
        $this->setCreatedAt($t, Carbon::create(2026, 11, 4, 8, 0, 0));

        $this->wf()->resolve($t, $agent, 'primera');
        $first = AttentionLog::first()->getAttributes();

        Carbon::setTestNow(Carbon::create(2026, 11, 4, 15, 0, 0));
        $this->wf()->reopen($t->fresh(), $manager);
        $this->assertSame('assigned', $this->row($t)->status);

        $this->wf()->resolve($t->fresh(), $agent, 'segunda');

        $this->assertSame(2, AttentionLog::where('ticket_id', $t->id)->count());
        $rows = AttentionLog::orderBy('id')->get();
        $this->assertEquals($first, $rows[0]->getAttributes());
        $this->assertSame(1, (int) $rows[1]->reopened_count);
        $this->assertSame(2, Message::where('ticket_id', $t->id)->count());
        $this->assertSame(2, TicketEvent::where('ticket_id', $t->id)->where('type', 'resolved')->count());
    }

    // =====================================================================
    // closeManually
    // =====================================================================

    public function test_cierre_manual_spam_por_agente_asignado(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::InProgress, $agent, ['closes_at' => '2026-11-07 10:00:00']);

        $this->wf()->closeManually($t, $agent, CloseReason::Spam, null);

        $row = $this->row($t);
        $this->assertSame('closed', $row->status);
        $this->assertTrue(Carbon::parse($row->closed_at)->equalTo(now()));
        $this->assertSame($agent->id, $row->closed_by);
        $this->assertSame('spam', $row->close_reason);
        $this->assertNull($row->closes_at);
        $ev = $this->lastEvent($t, 'closed');
        $this->assertNotNull($ev);
        $this->assertSame($agent->id, $ev->actor_id);
        $this->assertSame('spam', $ev->meta['reason'] ?? null);
        $this->notifier->shouldHaveReceived('ticketClosed')->once();
    }

    public function test_cierre_auto_timeout_manual_prohibido(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Resolved, $this->makeAgent());
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::AutoTimeout, null), $t);
    }

    public function test_cierre_admin_solo_supervisor(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->closeManually($t, $agent, CloseReason::Admin, null), $t);
        $this->wf()->closeManually($t, $manager, CloseReason::Admin, null);
        $this->assertSame('admin', $this->row($t)->close_reason);
        $this->assertSame($manager->id, $this->row($t)->closed_by);
    }

    public function test_cierre_manual_agente_no_asignado_y_cliente_rechazados(): void
    {
        $client = $this->makeUser();
        $t = $this->ticket($client, TicketStatus::Assigned, $this->makeAgent());
        foreach ([$this->makeAgent(), $client, $this->makeUser()] as $actor) {
            foreach ([CloseReason::Spam, CloseReason::Duplicate, CloseReason::Admin] as $reason) {
                $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->closeManually($t, $actor, $reason, null), $t);
            }
        }
    }

    public function test_cierre_duplicado_exige_original_valido(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Assigned, $this->makeAgent());
        $orig = $this->ticket($client, TicketStatus::Resolved, $this->makeAgent());

        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::Duplicate, null), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::Duplicate, 999999), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::Duplicate, $t->id), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::Duplicate, 0), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t, $manager, CloseReason::Duplicate, -1), $t);

        $this->wf()->closeManually($t, $manager, CloseReason::Duplicate, $orig->id);

        $row = $this->row($t);
        $this->assertSame('closed', $row->status);
        $this->assertSame('duplicate', $row->close_reason);
        $this->assertSame($orig->id, (int) $row->related_ticket_id);
        $ev = $this->lastEvent($t, 'closed');
        $this->assertSame('duplicate', $ev->meta['reason'] ?? null);
        $this->assertSame($orig->id, (int) ($ev->meta['duplicate_of'] ?? 0));
    }

    public function test_cierre_manual_ya_cerrado_y_ya_reabierto(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Assigned, $agent);

        $this->wf()->closeManually($t, $manager, CloseReason::Spam, null);
        $closedRow = (array) $this->row($t);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t->fresh(), $manager, CloseReason::Spam, null), $t);
        // copia obsoleta (aún "assigned" en memoria)
        $this->assertRejectsAny(fn () => $this->wf()->closeManually($t, $manager, CloseReason::Admin, null), $t);
        $this->assertSame($closedRow, (array) $this->row($t));

        // reabrir y volver a cerrar: debe funcionar una vez y luego rechazar
        $this->wf()->reopen($t->fresh(), $manager);
        $this->assertNotSame('closed', $this->row($t)->status);
        $this->wf()->closeManually($t->fresh(), $manager, CloseReason::Admin, null);
        $this->assertSame('admin', $this->row($t)->close_reason);
        $this->assertRejects(\DomainException::class, fn () => $this->wf()->closeManually($t->fresh(), $manager, CloseReason::Admin, null), $t);
    }

    // =====================================================================
    // reopen
    // =====================================================================

    public function test_reopen_solo_supervisor_no_solicitante_y_en_resolved_o_closed(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $resolved = $this->ticket($client, TicketStatus::Resolved, $agent);

        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->reopen($resolved, $client), $resolved);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->reopen($resolved, $agent), $resolved);
        $this->assertRejects(AuthorizationException::class, fn () => $this->wf()->reopen($resolved, $this->makeUser()), $resolved);

        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress, TicketStatus::WaitingCustomer] as $s) {
            $t = $this->ticket($client, $s, $s === TicketStatus::Open ? null : $agent);
            $this->assertRejectsAny(fn () => $this->wf()->reopen($t, $manager), $t);
        }
    }

    public function test_reopen_limpia_campos_y_conserva_agente_con_permiso(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Closed, $agent, [
            'reopened_count' => 1,
            'resolved_at' => '2026-11-01 10:00:00',
            'closes_at' => '2026-11-03 10:00:00',
            'closed_at' => '2026-11-03 10:00:00',
            'closed_by' => $manager->id,
            'close_reason' => 'admin',
            'close_reminder_sent_at' => '2026-11-02 10:00:00',
            'unassigned_alert_sent_at' => '2026-11-02 10:00:00',
            'escalated_at' => '2026-11-02 10:00:00',
        ]);

        $this->wf()->reopen($t, $manager);

        $row = $this->row($t);
        $this->assertSame('assigned', $row->status);
        $this->assertSame($agent->id, $row->assigned_to);
        $this->assertSame(2, (int) $row->reopened_count);
        foreach (['resolved_at', 'closes_at', 'closed_at', 'closed_by', 'close_reason', 'close_reminder_sent_at', 'unassigned_alert_sent_at', 'escalated_at'] as $col) {
            $this->assertNull($row->$col, "$col debía quedar en null");
        }
        $this->assertSame($manager->id, $this->lastEvent($t)->actor_id);
        $this->notifier->shouldHaveReceived('ticketReopened')->once();
    }

    public function test_reopen_agente_sin_permiso_deja_ticket_abierto_sin_agente(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Resolved, $agent, ['resolved_at' => now()->subDay(), 'closes_at' => now()->addDay()]);
        $this->revokeAgent($agent);

        $this->wf()->reopen($t, $manager);

        $row = $this->row($t);
        $this->assertSame('open', $row->status);
        $this->assertNull($row->assigned_to);
        $this->assertSame(1, (int) $row->reopened_count);
    }

    public function test_reopen_con_agente_igual_al_solicitante_deja_open_sin_agente(): void
    {
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $t = $this->ticket($agent, TicketStatus::Resolved, $agent);

        $this->wf()->reopen($t, $manager);

        $row = $this->row($t);
        $this->assertSame('open', $row->status);
        $this->assertNull($row->assigned_to);
    }

    public function test_reopen_ticket_sin_agente_queda_open(): void
    {
        $manager = $this->makeManager();
        $t = $this->ticket($this->makeUser(), TicketStatus::Closed);
        $this->wf()->reopen($t, $manager);
        $this->assertSame('open', $this->row($t)->status);
    }

    public function test_reopen_dos_veces_seguidas_la_segunda_se_rechaza(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $t = $this->ticket($client, TicketStatus::Resolved, $this->makeAgent());
        $stale = Ticket::find($t->id);

        $this->wf()->reopen($t, $manager);

        $this->assertRejectsAny(fn () => $this->wf()->reopen($stale, $manager), $t);
        $this->assertSame(1, (int) $this->row($t)->reopened_count);
    }

    // =====================================================================
    // closeExpired
    // =====================================================================

    public function test_close_expired_limites_exactos(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $exact = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()]);
        $before = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()->subSecond()]);
        $after = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()->addSecond()]);

        $n = $this->wf()->closeExpired();

        $this->assertSame(2, $n);
        foreach ([$exact, $before] as $t) {
            $row = $this->row($t);
            $this->assertSame('closed', $row->status);
            $this->assertSame('auto_timeout', $row->close_reason);
            $this->assertNull($row->closed_by);
            $this->assertTrue(Carbon::parse($row->closed_at)->equalTo(now()));
            $ev = $this->lastEvent($t, 'closed');
            $this->assertNotNull($ev);
            $this->assertNull($ev->actor_id);
        }
        $this->assertSame('resolved', $this->row($after)->status);
        $this->assertSame(0, TicketEvent::where('ticket_id', $after->id)->where('type', 'closed')->count());
        $this->notifier->shouldHaveReceived('ticketClosed')->times(2);
    }

    public function test_close_expired_no_toca_no_resueltos_ni_ya_cerrados_e_idempotente(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $past = now()->subDay();
        $others = [];
        foreach ([TicketStatus::Open, TicketStatus::Assigned, TicketStatus::InProgress, TicketStatus::WaitingCustomer] as $s) {
            $others[] = $this->ticket($client, $s, $s === TicketStatus::Open ? null : $agent, ['closes_at' => $past]);
        }
        $closed = $this->ticket($client, TicketStatus::Closed, $agent, [
            'closes_at' => $past, 'closed_at' => '2026-10-01 10:00:00', 'close_reason' => 'spam', 'closed_by' => $agent->id,
        ]);
        $closedBefore = (array) $this->row($closed);
        $eventsBefore = TicketEvent::count();
        $rows = array_map(fn ($t) => (array) $this->row($t), $others);

        $this->assertSame(0, $this->wf()->closeExpired());

        foreach ($others as $i => $t) {
            $this->assertSame($rows[$i], (array) $this->row($t));
        }
        $this->assertSame($closedBefore, (array) $this->row($closed));
        $this->assertSame($eventsBefore, TicketEvent::count());
        $this->notifier->shouldNotHaveReceived('ticketClosed');

        // idempotencia con uno vencido
        $due = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => $past]);
        $this->assertSame(1, $this->wf()->closeExpired());
        $this->assertSame(0, $this->wf()->closeExpired());
        $this->assertSame(1, TicketEvent::where('ticket_id', $due->id)->where('type', 'closed')->count());
        $this->notifier->shouldHaveReceived('ticketClosed')->once();
    }

    public function test_close_expired_no_cierra_ticket_reabierto_entre_lectura_y_cierre(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $race = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()->subHour(), 'resolved_at' => now()->subDays(3)]);
        $plain = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()->subHour()]);

        $fired = false;
        DB::listen(function ($query) use (&$fired, $race) {
            if ($fired || ! str_starts_with(strtolower(ltrim($query->sql)), 'select') || ! str_contains($query->sql, 'support_tickets')) {
                return;
            }
            $fired = true; // el cliente responde justo después de la lectura de candidatos
            DB::table('support_tickets')->where('id', $race->id)
                ->update(['status' => 'assigned', 'closes_at' => null, 'resolved_at' => null]);
        });

        $n = $this->wf()->closeExpired();

        $this->assertTrue($fired, 'La prueba no pudo interceptar la lectura de candidatos.');
        $this->assertSame(1, $n);
        $row = $this->row($race);
        $this->assertSame('assigned', $row->status);
        $this->assertNull($row->closed_at);
        $this->assertNull($row->close_reason);
        $this->assertSame(0, TicketEvent::where('ticket_id', $race->id)->where('type', 'closed')->count());
        $this->assertSame('closed', $this->row($plain)->status);
        $this->notifier->shouldHaveReceived('ticketClosed')->once();
    }

    public function test_close_expired_un_fallo_no_frena_a_los_demas(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $a = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()->subHour()]);
        $bad = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()->subHour()]);
        $c = $this->ticket($client, TicketStatus::Resolved, $agent, ['closes_at' => now()->subHour()]);

        Event::listen('eloquent.creating: '.TicketEvent::class, function ($model) use ($bad) {
            if ((int) $model->ticket_id === $bad->id) {
                throw new \RuntimeException('fallo simulado');
            }
        });
        Event::listen('eloquent.saving: '.Ticket::class, function ($model) use ($bad) {
            if ((int) $model->getKey() === $bad->id) {
                throw new \RuntimeException('fallo simulado');
            }
        });

        try {
            $n = $this->wf()->closeExpired();
        } finally {
            Event::forget('eloquent.creating: '.TicketEvent::class);
            Event::forget('eloquent.saving: '.Ticket::class);
        }

        $this->assertSame(2, $n);
        $this->assertSame('closed', $this->row($a)->status);
        $this->assertSame('closed', $this->row($c)->status);
        $this->assertSame('resolved', $this->row($bad)->status, 'El ticket fallido debió revertirse entero.');
        $this->assertSame(0, TicketEvent::where('ticket_id', $bad->id)->where('type', 'closed')->count());
        $this->notifier->shouldHaveReceived('ticketClosed')->times(2);
    }

    public function test_ventana_de_reapertura_cambiada_no_afecta_a_resueltos_previos(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t1 = $this->ticket($client, TicketStatus::Assigned, $agent);
        $this->wf()->resolve($t1, $agent, 'uno');
        Setting::set('reopen_window_days', 1);
        $t2 = $this->ticket($client, TicketStatus::Assigned, $agent);
        $this->wf()->resolve($t2, $agent, 'dos');

        $this->assertTrue(Carbon::parse($this->row($t1)->closes_at)->equalTo(now()->addDays(3)));
        $this->assertTrue(Carbon::parse($this->row($t2)->closes_at)->equalTo(now()->addDay()));

        Carbon::setTestNow(now()->addDay());
        $this->assertSame(1, $this->wf()->closeExpired());
        $this->assertSame('resolved', $this->row($t1)->status);
        $this->assertSame('closed', $this->row($t2)->status);
    }

    // =====================================================================
    // Asignación
    // =====================================================================

    public function test_self_assign_basico_y_estados_conservados(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();

        $open = $this->ticket($client, TicketStatus::Open);
        $this->asg()->selfAssign($open, $agent);
        $this->assertSame('assigned', $this->row($open)->status);
        $this->assertSame($agent->id, $this->row($open)->assigned_to);
        $ev = $this->lastEvent($open, 'assigned');
        $this->assertNotNull($ev);
        $this->assertSame($agent->id, $ev->actor_id);

        foreach ([TicketStatus::InProgress, TicketStatus::WaitingCustomer] as $s) {
            $t = $this->ticket($client, $s);
            $this->asg()->selfAssign($t, $agent);
            $this->assertSame($s->value, $this->row($t)->status);
            $this->assertSame($agent->id, $this->row($t)->assigned_to);
        }
    }

    public function test_self_assign_rechazos(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $requesterAgent = $this->makeAgent();
        $manager = $this->makeManager();

        $t = $this->ticket($client, TicketStatus::Open);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->selfAssign($t, $this->makeUser()), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->selfAssign($t, $client), $t);

        $own = $this->ticket($requesterAgent, TicketStatus::Open);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->selfAssign($own, $requesterAgent), $own);

        $closed = $this->ticket($client, TicketStatus::Closed);
        $this->assertRejectsAny(fn () => $this->asg()->selfAssign($closed, $agent), $closed);

        $taken = $this->ticket($client, TicketStatus::Assigned, $manager);
        $this->assertRejectsAny(fn () => $this->asg()->selfAssign($taken, $agent), $taken);
        $this->assertSame($manager->id, $this->row($taken)->assigned_to);
    }

    public function test_self_assign_atomico_con_copias_obsoletas(): void
    {
        $client = $this->makeUser();
        $a = $this->makeAgent();
        $b = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Open);
        $copyA = Ticket::find($t->id);
        $copyB = Ticket::find($t->id);

        $this->asg()->selfAssign($copyA, $a);

        $events = TicketEvent::count();
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->selfAssign($copyB, $b), $t);
        $this->assertSame($a->id, $this->row($t)->assigned_to);
        $this->assertSame($events, TicketEvent::count());
        $this->assertSame(1, TicketEvent::where('ticket_id', $t->id)->where('type', 'assigned')->count());
    }

    public function test_self_assign_copia_obsoleta_con_ticket_cerrado_en_bd(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Open);
        $stale = Ticket::find($t->id);
        DB::table('support_tickets')->where('id', $t->id)->update(['status' => 'closed']);

        $this->assertRejectsAny(fn () => $this->asg()->selfAssign($stale, $agent), $t);
        $this->assertNull($this->row($t)->assigned_to);
    }

    public function test_assign_camino_feliz_y_destinos_validos(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();
        $onlyManage = $this->withPermissions($this->makeUser(), [SupportPermission::MANAGE]);

        $t = $this->ticket($client, TicketStatus::Open);
        $this->asg()->assign($t, $agent, $manager);
        $this->assertSame($agent->id, $this->row($t)->assigned_to);
        $this->assertSame('assigned', $this->row($t)->status);
        $ev = $this->lastEvent($t, 'assigned');
        $this->assertSame($manager->id, $ev->actor_id);

        $this->asg()->assign($t->fresh(), $onlyManage, $manager);
        $this->assertSame($onlyManage->id, $this->row($t)->assigned_to);
    }

    public function test_assign_rechazos(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();
        $plainAgent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::InProgress, $agent);

        // actor sin ser supervisor
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->assign($t, $plainAgent, $plainAgent), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->assign($t, $plainAgent, $agent), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->assign($t, $plainAgent, $client), $t);
        $this->assertRejects(AuthorizationException::class, fn () => $this->asg()->assign($t, $plainAgent, $this->makeUser()), $t);

        // destino inválido
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->assign($t, $this->makeUser(), $manager), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->assign($t, $client, $manager), $t);
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->assign($t, $this->withPermissions($this->makeUser(), [SupportPermission::REPORTS]), $manager), $t);

        // mismo agente
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->assign($t, $agent, $manager), $t);

        // estado
        foreach ([TicketStatus::Resolved, TicketStatus::Closed] as $s) {
            $x = $this->ticket($client, $s, $agent);
            $this->assertRejectsAny(fn () => $this->asg()->assign($x, $plainAgent, $manager), $x);
        }
    }

    public function test_assign_destino_que_es_el_solicitante_es_domain(): void
    {
        $manager = $this->makeManager();
        $agentRequester = $this->makeAgent();
        $t = $this->ticket($agentRequester, TicketStatus::Open);
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->assign($t, $agentRequester, $manager), $t);
    }

    public function test_assign_con_copia_obsoleta_agente_ya_cambiado_o_ticket_cerrado(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $a = $this->makeAgent();
        $b = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Assigned, $a);
        $stale = Ticket::find($t->id);

        DB::table('support_tickets')->where('id', $t->id)->update(['assigned_to' => $b->id]);
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->assign($stale, $b, $manager), $t);
        $this->assertSame($b->id, $this->row($t)->assigned_to);

        $stale = Ticket::find($t->id);
        DB::table('support_tickets')->where('id', $t->id)->update(['status' => 'closed']);
        $this->assertRejectsAny(fn () => $this->asg()->assign($stale, $a, $manager), $t);
        $this->assertSame($b->id, $this->row($t)->assigned_to);
    }

    public function test_assign_a_agente_que_perdio_el_permiso_en_el_momento(): void
    {
        $client = $this->makeUser();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();
        $t = $this->ticket($client, TicketStatus::Open);
        $this->revokeAgent($agent);
        $this->assertRejects(\DomainException::class, fn () => $this->asg()->assign($t, $agent, $manager), $t);
    }

    // =====================================================================
    // releaseOrphans
    // =====================================================================

    public function test_release_orphans_completo(): void
    {
        $client = $this->makeUser();
        $gone = $this->makeAgent();
        $fine = $this->makeAgent();
        $manager = $this->withPermissions($this->makeUser(), [SupportPermission::MANAGE]); // sin support.agent

        $orphanTickets = [
            $this->ticket($client, TicketStatus::Assigned, $gone),
            $this->ticket($client, TicketStatus::InProgress, $gone),
            $this->ticket($client, TicketStatus::WaitingCustomer, $gone),
        ];
        $resolved = $this->ticket($client, TicketStatus::Resolved, $gone, ['closes_at' => now()->addDay()]);
        $closed = $this->ticket($client, TicketStatus::Closed, $gone);
        $keptFine = $this->ticket($client, TicketStatus::Assigned, $fine);
        $keptManager = $this->ticket($client, TicketStatus::InProgress, $manager);
        $unassigned = $this->ticket($client, TicketStatus::Open);

        $this->revokeAgent($gone);

        $this->assertSame(3, $this->asg()->releaseOrphans());

        foreach ($orphanTickets as $t) {
            $row = $this->row($t);
            $this->assertSame('open', $row->status);
            $this->assertNull($row->assigned_to);
            $ev = $this->lastEvent($t, 'unassigned');
            $this->assertNotNull($ev);
            $this->assertNull($ev->actor_id);
            $this->assertSame('permission_removed', $ev->meta['reason'] ?? null);
        }
        $this->assertSame($gone->id, $this->row($resolved)->assigned_to);
        $this->assertSame('resolved', $this->row($resolved)->status);
        $this->assertSame($gone->id, $this->row($closed)->assigned_to);
        $this->assertSame($fine->id, $this->row($keptFine)->assigned_to);
        $this->assertSame('assigned', $this->row($keptFine)->status);
        $this->assertSame($manager->id, $this->row($keptManager)->assigned_to);
        $this->assertSame('open', $this->row($unassigned)->status);
        foreach ([$resolved, $closed, $keptFine, $keptManager, $unassigned] as $t) {
            $this->assertSame(0, TicketEvent::where('ticket_id', $t->id)->where('type', 'unassigned')->count());
        }

        $this->notifier->shouldHaveReceived('ticketsOrphaned')
            ->once()
            ->withArgs(fn ($c) => count($c) === 3);

        // idempotente
        $this->assertSame(0, $this->asg()->releaseOrphans());
        $this->notifier->shouldHaveReceived('ticketsOrphaned')->once();
        $this->assertSame(3, TicketEvent::where('type', 'unassigned')->count());
    }

    public function test_release_orphans_sin_huerfanos_no_notifica(): void
    {
        $client = $this->makeUser();
        $this->ticket($client, TicketStatus::Assigned, $this->makeAgent());
        $this->assertSame(0, $this->asg()->releaseOrphans());
        $this->notifier->shouldNotHaveReceived('ticketsOrphaned');
    }

    public function test_release_orphans_por_rol_quitado(): void
    {
        $client = $this->makeUser();
        $permission = Permission::firstOrCreate(['name' => SupportPermission::AGENT, 'guard_name' => 'web']);
        $role = Role::create(['name' => 'Soporte adversarial', 'guard_name' => 'web']);
        $role->givePermissionTo($permission);
        $agent = $this->makeUser();
        $agent->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $t = $this->ticket($client, TicketStatus::InProgress, $agent->fresh());
        $this->assertSame(0, $this->asg()->releaseOrphans(), 'Con el rol vigente no hay huérfanos.');

        $agent->removeRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertSame(1, $this->asg()->releaseOrphans());
        $this->assertNull($this->row($t)->assigned_to);
        $this->assertSame('open', $this->row($t)->status);
    }
}
