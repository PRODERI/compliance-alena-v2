<?php

namespace Tests\Feature\Support\Services;

use App\Enums\Support\SupportPermission;
use App\Enums\Support\TicketStatus;
use App\Models\Role;
use App\Models\Support\Event;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketAssignmentService;
use App\Services\Support\TicketNotificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class TicketAssignmentServiceTest extends ServiceTestCase
{
    private function svc(): TicketAssignmentService
    {
        return app(TicketAssignmentService::class);
    }

    private function notif(): MockInterface
    {
        return $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldIgnoreMissing());
    }

    /** @param  array<mixed>  $attrs */
    private function force(Ticket $ticket, array $attrs): void
    {
        DB::table('support_tickets')->where('id', $ticket->id)->update($attrs);
    }

    // ---------------------------------------------------------------- selfAssign

    public function test_self_assign_asigna_y_pasa_open_a_assigned(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['last_activity_at' => now()->subDays(3)]);

        $result = $this->svc()->selfAssign($ticket, $agent);

        $this->assertSame($agent->id, $result->assigned_to);
        $this->assertSame(TicketStatus::Assigned, $result->status);
        $this->assertTrue($result->relationLoaded('agent'));
        $this->assertSame($agent->id, $result->agent->id);
        $fresh = $ticket->fresh();
        $this->assertSame($agent->id, $fresh->assigned_to);
        $this->assertSame(TicketStatus::Assigned, $fresh->status);
        $this->assertTrue($fresh->last_activity_at->greaterThan(now()->subMinute()));
    }

    public function test_self_assign_conserva_el_estado_si_no_estaba_open(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::InProgress]);

        $result = $this->svc()->selfAssign($ticket, $agent);

        $this->assertSame(TicketStatus::InProgress, $result->status);
        $this->assertSame($agent->id, $ticket->fresh()->assigned_to);
    }

    public function test_self_assign_supervisor_puede_tomar_un_ticket(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $ticket = $this->makeTicket($this->makeUser());

        $this->assertSame($manager->id, $this->svc()->selfAssign($ticket, $manager)->assigned_to);
    }

    public function test_self_assign_registra_evento_assigned(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser());

        $this->svc()->selfAssign($ticket, $agent);

        $event = Event::where('type', 'assigned')->sole();
        $this->assertSame($ticket->id, $event->ticket_id);
        $this->assertSame($agent->id, $event->actor_id);
        $this->assertNull($event->from_value);
        $this->assertSame($agent->id, $event->to_value);
    }

    public function test_self_assign_cliente_ajeno_no_autorizado(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser());

        $this->expectException(AuthorizationException::class);
        $this->svc()->selfAssign($ticket, $this->makeUser());
    }

    public function test_self_assign_solicitante_agente_o_supervisor_no_autorizado(): void
    {
        $this->notif();

        foreach ([$this->makeAgent(), $this->makeManager()] as $requester) {
            $ticket = $this->makeTicket($requester);
            try {
                $this->svc()->selfAssign($ticket, $requester);
                $this->fail('Debió lanzar AuthorizationException');
            } catch (AuthorizationException) {
                $this->assertNull($ticket->fresh()->assigned_to);
            }
        }
        $this->assertSame(0, Event::count());
    }

    public function test_self_assign_ticket_ya_asignado_o_cerrado_no_autorizado(): void
    {
        $this->notif();
        $owner = $this->makeAgent();
        $other = $this->makeAgent();

        $assigned = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $owner->id]);
        $closed = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);

        foreach ([$assigned, $closed] as $ticket) {
            try {
                $this->svc()->selfAssign($ticket, $other);
                $this->fail('Debió lanzar AuthorizationException');
            } catch (AuthorizationException) {
            }
        }
        $this->assertSame($owner->id, $assigned->fresh()->assigned_to);
        $this->assertNull($closed->fresh()->assigned_to);
        $this->assertSame(0, Event::count());
    }

    public function test_self_assign_carrera_gana_el_primero(): void
    {
        $notif = $this->notif();
        $notif->shouldReceive('ticketAssigned')->once();
        $a = $this->makeAgent();
        $b = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser());
        $staleA = $ticket->fresh();
        $staleB = $ticket->fresh();

        $this->svc()->selfAssign($staleA, $a);

        try {
            $this->svc()->selfAssign($staleB, $b);
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame('Este ticket ya fue tomado por otro agente.', $e->getMessage());
        }

        $this->assertSame($a->id, $ticket->fresh()->assigned_to);
        $this->assertSame(1, Event::where('type', 'assigned')->count());
    }

    public function test_self_assign_ticket_resuelto_o_cerrado_entre_tanto_no_se_asigna(): void
    {
        $notif = $this->notif();
        $notif->shouldNotReceive('ticketAssigned');
        $agent = $this->makeAgent();

        foreach (['resolved', 'closed'] as $status) {
            $ticket = $this->makeTicket($this->makeUser());
            $stale = $ticket->fresh();
            $this->force($ticket, ['status' => $status]);

            try {
                $this->svc()->selfAssign($stale, $agent);
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException $e) {
                $this->assertSame('Este ticket ya fue tomado por otro agente.', $e->getMessage());
            }
            $fresh = $ticket->fresh();
            $this->assertNull($fresh->assigned_to);
            $this->assertSame($status, $fresh->status->value);
        }
        $this->assertSame(0, Event::count());
    }

    public function test_self_assign_notifica_una_vez_despues_del_commit_con_agente_cargado(): void
    {
        $levels = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$levels) {
            $m->shouldReceive('ticketAssigned')->once()->andReturnUsing(function (Ticket $t) use (&$levels) {
                $levels[] = DB::transactionLevel();
                $this->assertTrue($t->relationLoaded('agent'));
                $this->assertNotNull($t->assigned_to);
            });
        });

        $this->svc()->selfAssign($this->makeTicket($this->makeUser()), $this->makeAgent());

        $this->assertSame([0], $levels);
    }

    public function test_self_assign_fallo_de_notificacion_no_rompe_la_asignacion(): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldReceive('ticketAssigned')->andThrow(new \RuntimeException('smtp caído'));
        });
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser());

        $result = $this->svc()->selfAssign($ticket, $agent);

        $this->assertSame($agent->id, $result->assigned_to);
        $this->assertSame($agent->id, $ticket->fresh()->assigned_to);
        $this->assertSame(1, Event::where('type', 'assigned')->count());
    }

    // ---------------------------------------------------------------- assign

    public function test_assign_reasigna_registra_from_to_y_actor(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $old = $this->makeAgent();
        $new = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::InProgress, 'assigned_to' => $old->id]);

        $result = $this->svc()->assign($ticket, $new, $manager);

        $this->assertSame($new->id, $result->assigned_to);
        $this->assertSame(TicketStatus::InProgress, $result->status);
        $this->assertTrue($result->relationLoaded('agent'));
        $event = Event::where('type', 'assigned')->sole();
        $this->assertSame($manager->id, $event->actor_id);
        $this->assertSame($old->id, $event->from_value);
        $this->assertSame($new->id, $event->to_value);
    }

    public function test_assign_ticket_open_sin_agente_pasa_a_assigned_con_from_nulo(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['last_activity_at' => now()->subDays(2)]);

        $result = $this->svc()->assign($ticket, $agent, $manager);

        $this->assertSame(TicketStatus::Assigned, $result->status);
        $this->assertNull(Event::where('type', 'assigned')->sole()->from_value);
        $this->assertTrue($ticket->fresh()->last_activity_at->greaterThan(now()->subMinute()));
    }

    public function test_assign_permite_asignar_a_un_supervisor_y_en_waiting_customer(): void
    {
        $this->notif();
        $actor = $this->makeManager();
        $target = $this->makeManager();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::WaitingCustomer, 'assigned_to' => $this->makeAgent()->id]);

        $result = $this->svc()->assign($ticket, $target, $actor);

        $this->assertSame($target->id, $result->assigned_to);
        $this->assertSame(TicketStatus::WaitingCustomer, $result->status);
    }

    public function test_assign_no_autorizados(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $target = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser());

        foreach ([$this->makeUser(), $agent] as $actor) {
            try {
                $this->svc()->assign($ticket, $target, $actor);
                $this->fail('Debió lanzar AuthorizationException');
            } catch (AuthorizationException) {
            }
        }

        $manager = $this->makeManager();
        try {
            $this->svc()->assign($this->makeTicket($manager), $target, $manager);
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
        }

        $closed = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);
        try {
            $this->svc()->assign($closed, $target, $manager);
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
        }

        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertSame(0, Event::count());
    }

    public function test_assign_agente_invalido(): void
    {
        $this->notif();
        $manager = $this->makeManager();
        $requesterAgent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser());
        $ownTicket = $this->makeTicket($requesterAgent);

        $ghost = new User;
        $ghost->forceFill(['id' => (string) Str::uuid()]);

        $cases = [[$ticket, $this->makeUser()], [$ownTicket, $requesterAgent], [$ticket, $ghost]];
        foreach ($cases as [$t, $target]) {
            try {
                $this->svc()->assign($t, $target, $manager);
                $this->fail('Debió lanzar DomainException');
            } catch (\DomainException $e) {
                $this->assertSame('El usuario elegido no puede atender este ticket.', $e->getMessage());
            }
        }
        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertNull($ownTicket->fresh()->assigned_to);
        $this->assertSame(0, Event::count());
    }

    public function test_assign_mismo_agente_rechazado(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => $agent->id]);

        try {
            $this->svc()->assign($ticket, $agent, $this->makeManager());
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame('El ticket ya está asignado a ese agente.', $e->getMessage());
        }
        $this->assertSame(0, Event::count());
    }

    public function test_assign_ticket_resuelto_rechazado(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Resolved, 'resolved_at' => now(), 'closes_at' => now()->addDays(3)]);

        try {
            $this->svc()->assign($ticket, $this->makeAgent(), $this->makeManager());
            $this->fail('Debió lanzar DomainException');
        } catch (\DomainException $e) {
            $this->assertSame('Solo se pueden asignar tickets en atención.', $e->getMessage());
        }
        $this->assertNull($ticket->fresh()->assigned_to);
    }

    public function test_assign_cerrado_lanza_authorization(): void
    {
        $this->notif();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closed_at' => now()]);

        $this->expectException(AuthorizationException::class);
        $this->svc()->assign($ticket, $this->makeAgent(), $this->makeManager());
    }

    public function test_assign_reautoriza_con_la_fila_bloqueada(): void
    {
        $notif = $this->notif();
        $notif->shouldNotReceive('ticketAssigned');
        $ticket = $this->makeTicket($this->makeUser());
        $stale = $ticket->fresh();
        $this->force($ticket, ['status' => 'closed', 'closed_at' => now()]);

        try {
            $this->svc()->assign($stale, $this->makeAgent(), $this->makeManager());
            $this->fail('Debió lanzar AuthorizationException');
        } catch (AuthorizationException) {
            $this->assertNull($ticket->fresh()->assigned_to);
            $this->assertSame(TicketStatus::Closed, $ticket->fresh()->status);
            $this->assertSame(0, Event::count());
        }
    }

    public function test_assign_con_copia_obsoleta_compara_contra_el_agente_real(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser());
        $stale = $ticket->fresh();
        $this->force($ticket, ['assigned_to' => $agent->id, 'status' => 'assigned']);

        $this->expectException(\DomainException::class);
        $this->svc()->assign($stale, $agent, $this->makeManager());
    }

    public function test_assign_notifica_una_vez_despues_del_commit(): void
    {
        $levels = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$levels) {
            $m->shouldReceive('ticketAssigned')->once()->andReturnUsing(function (Ticket $t) use (&$levels) {
                $levels[] = DB::transactionLevel();
                $this->assertTrue($t->relationLoaded('agent'));
            });
        });

        $this->svc()->assign($this->makeTicket($this->makeUser()), $this->makeAgent(), $this->makeManager());

        $this->assertSame([0], $levels);
    }

    public function test_assign_fallo_de_notificacion_no_rompe_la_asignacion(): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldReceive('ticketAssigned')->andThrow(new \RuntimeException('x'));
        });
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser());

        $this->svc()->assign($ticket, $agent, $this->makeManager());

        $this->assertSame($agent->id, $ticket->fresh()->assigned_to);
        $this->assertSame(1, Event::where('type', 'assigned')->count());
    }

    // ---------------------------------------------------------------- releaseOrphans

    /** @param  array<mixed>  $state */
    private function orphanTicket(User $agent, array $state = []): Ticket
    {
        return $this->makeTicket($this->makeUser(), array_merge([
            'status' => TicketStatus::InProgress,
            'assigned_to' => $agent->id,
            'unassigned_alert_sent_at' => now()->subHour(),
            'escalated_at' => now()->subHour(),
            'last_activity_at' => now()->subDays(2),
        ], $state));
    }

    public function test_release_orphans_libera_ticket_de_agente_sin_permiso(): void
    {
        $this->notif();
        $ex = $this->makeUser();
        $ticket = $this->orphanTicket($ex);

        $this->assertSame(1, $this->svc()->releaseOrphans());

        $fresh = $ticket->fresh();
        $this->assertNull($fresh->assigned_to);
        $this->assertSame(TicketStatus::Open, $fresh->status);
        $this->assertNull($fresh->unassigned_alert_sent_at);
        $this->assertNull($fresh->escalated_at);
        $this->assertTrue($fresh->last_activity_at->greaterThan(now()->subMinute()));
        $event = Event::where('type', 'unassigned')->sole();
        $this->assertNull($event->actor_id);
        $this->assertSame($ex->id, $event->from_value);
        $this->assertNull($event->to_value);
        $this->assertSame(['reason' => 'permission_removed'], $event->meta);
    }

    public function test_release_orphans_agente_que_perdio_el_permiso_directo(): void
    {
        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->orphanTicket($agent, ['status' => TicketStatus::WaitingCustomer]);

        $this->assertSame(0, $this->svc()->releaseOrphans());

        $agent->revokePermissionTo(SupportPermission::AGENT);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertSame(1, $this->svc()->releaseOrphans());
        $this->assertNull($ticket->fresh()->assigned_to);
    }

    public function test_release_orphans_permiso_via_rol_se_mantiene_y_se_libera_al_quitar_el_rol(): void
    {
        $this->notif();
        $role = Role::create(['name' => 'Soporte demo', 'guard_name' => 'web']);
        $permission = Permission::firstOrCreate(['name' => SupportPermission::AGENT, 'guard_name' => 'web']);
        $role->givePermissionTo($permission);
        $user = $this->makeUser();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $ticket = $this->orphanTicket($user);

        $this->assertSame(0, $this->svc()->releaseOrphans());
        $this->assertSame($user->id, $ticket->fresh()->assigned_to);

        $user->fresh()->removeRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertSame(1, $this->svc()->releaseOrphans());
        $this->assertNull($ticket->fresh()->assigned_to);
    }

    public function test_release_orphans_supervisor_sin_permiso_agent_cuenta_como_agente(): void
    {
        $this->notif();
        $manager = $this->withPermissions($this->makeUser(), [SupportPermission::MANAGE]);
        $ticket = $this->orphanTicket($manager);

        $this->assertSame(0, $this->svc()->releaseOrphans());
        $this->assertSame($manager->id, $ticket->fresh()->assigned_to);
    }

    public function test_release_orphans_no_toca_resueltos_ni_cerrados_ni_sin_asignar(): void
    {
        $this->notif();
        $ex = $this->makeUser();
        $resolved = $this->orphanTicket($ex, ['status' => TicketStatus::Resolved, 'resolved_at' => now(), 'closes_at' => now()->addDays(3)]);
        $closed = $this->orphanTicket($ex, ['status' => TicketStatus::Closed, 'closed_at' => now()]);
        $unassigned = $this->makeTicket($this->makeUser());

        $this->assertSame(0, $this->svc()->releaseOrphans());

        $this->assertSame($ex->id, $resolved->fresh()->assigned_to);
        $this->assertSame(TicketStatus::Resolved, $resolved->fresh()->status);
        $this->assertSame($ex->id, $closed->fresh()->assigned_to);
        $this->assertNull($unassigned->fresh()->assigned_to);
        $this->assertSame(0, Event::count());
    }

    public function test_release_orphans_libera_si_el_agente_fue_eliminado(): void
    {
        if ($this->usingMysql()) {
            $this->markTestSkipped('MySQL aplica la llave foránea: no puede existir un ticket asignado a un usuario inexistente (ver la prueba siguiente).');
        }

        $this->notif();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Assigned, 'assigned_to' => (string) Str::uuid()]);

        $this->assertSame(1, $this->svc()->releaseOrphans());
        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertSame(TicketStatus::Open, $ticket->fresh()->status);
    }

    public function test_al_borrar_al_agente_mysql_deja_el_ticket_sin_agente_y_se_puede_tomar(): void
    {
        if (! $this->usingMysql()) {
            $this->markTestSkipped('Depende de la llave foránea ON DELETE SET NULL, que solo aplica MySQL.');
        }

        $this->notif();
        $agent = $this->makeAgent();
        $ticket = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::InProgress, 'assigned_to' => $agent->id]);

        $agent->delete();

        $this->assertNull($ticket->fresh()->assigned_to);
        $this->assertSame(0, $this->svc()->releaseOrphans(), 'Ya no hay agente al que quitarle el ticket');
        $this->assertContains($ticket->id, Ticket::unassigned()->pluck('id')->all());

        $taken = $this->svc()->selfAssign($ticket->fresh(), $this->makeAgent());

        $this->assertNotNull($taken->assigned_to);
        $this->assertSame(TicketStatus::InProgress, $taken->status, 'Un estado distinto de open se conserva');
    }

    public function test_release_orphans_es_idempotente(): void
    {
        $this->notif();
        $this->orphanTicket($this->makeUser());

        $this->assertSame(1, $this->svc()->releaseOrphans());
        $this->assertSame(0, $this->svc()->releaseOrphans());
        $this->assertSame(1, Event::where('type', 'unassigned')->count());
    }

    public function test_release_orphans_un_solo_aviso_con_todos_los_liberados_tras_el_commit(): void
    {
        $levels = [];
        $ids = null;
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$levels, &$ids) {
            $m->shouldReceive('ticketsOrphaned')->once()->andReturnUsing(function (Collection $tickets) use (&$levels, &$ids) {
                $levels[] = DB::transactionLevel();
                $ids = $tickets->pluck('id')->sort()->values()->all();
            });
        });
        $ex1 = $this->makeUser();
        $ex2 = $this->makeUser();
        $ok = $this->makeAgent();
        $t1 = $this->orphanTicket($ex1);
        $t2 = $this->orphanTicket($ex1, ['status' => TicketStatus::Assigned]);
        $t3 = $this->orphanTicket($ex2, ['status' => TicketStatus::WaitingCustomer]);
        $kept = $this->orphanTicket($ok);

        $this->assertSame(3, $this->svc()->releaseOrphans());

        $this->assertSame([0], $levels);
        $this->assertSame([$t1->id, $t2->id, $t3->id], $ids);
        $this->assertSame($ok->id, $kept->fresh()->assigned_to);
        $this->assertSame(3, Event::where('type', 'unassigned')->count());
    }

    public function test_release_orphans_sin_huerfanos_no_notifica(): void
    {
        $notif = $this->notif();
        $notif->shouldNotReceive('ticketsOrphaned');
        $this->orphanTicket($this->makeAgent());

        $this->assertSame(0, $this->svc()->releaseOrphans());
    }

    public function test_release_orphans_fallo_de_notificacion_no_rompe(): void
    {
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldReceive('ticketsOrphaned')->andThrow(new \RuntimeException('x'));
        });
        $ticket = $this->orphanTicket($this->makeUser());

        $this->assertSame(1, $this->svc()->releaseOrphans());
        $this->assertNull($ticket->fresh()->assigned_to);
    }
}
