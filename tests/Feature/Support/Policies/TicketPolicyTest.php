<?php

namespace Tests\Feature\Support\Policies;

use App\Enums\Support\SupportPermission;
use App\Enums\Support\TicketStatus;
use App\Models\Role;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Policies\Support\TicketPolicy;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\SupportTestCase;

class TicketPolicyTest extends SupportTestCase
{
    /** @param  array<mixed>  $state */
    private function ticketOf(User $requester, array $state = []): Ticket
    {
        $ticket = new Ticket([
            'requester_id' => $requester->id, 'category_id' => $this->category->id,
            'subject' => 'Asunto', 'description' => 'Descripción suficientemente larga',
        ]);
        $ticket->save();
        $ticket->forceFill($state)->save();

        return $ticket->fresh();
    }

    private function agent(string ...$extra): User
    {
        return $this->withPermissions($this->makeUser(), array_merge([SupportPermission::AGENT], $extra));
    }

    private function manager(): User
    {
        return $this->withPermissions($this->makeUser(), [SupportPermission::AGENT, SupportPermission::MANAGE]);
    }

    private function can(User $user, string $ability, Ticket $ticket): bool
    {
        return Gate::forUser($user)->allows($ability, $ticket);
    }

    public function test_la_politica_esta_registrada(): void
    {
        $this->assertInstanceOf(TicketPolicy::class, Gate::getPolicyFor(Ticket::class));
    }

    // ---------- Cliente ----------

    public function test_cliente_ve_y_responde_solo_lo_suyo(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $ticket = $this->ticketOf($owner);

        $this->assertTrue($this->can($owner, 'view', $ticket));
        $this->assertTrue($this->can($owner, 'reply', $ticket));
        $this->assertTrue($this->can($owner, 'downloadAttachment', $ticket));

        foreach (['view', 'reply', 'downloadAttachment', 'rate', 'viewInternal', 'addInternalNote', 'selfAssign', 'assign', 'work', 'close', 'reopen'] as $ability) {
            $this->assertFalse($this->can($other, $ability, $ticket), "Un cliente ajeno no debe poder '$ability'");
        }
    }

    public function test_cliente_nunca_trabaja_su_ticket(): void
    {
        $owner = $this->makeUser();
        $ticket = $this->ticketOf($owner, ['status' => TicketStatus::Resolved]);

        foreach (['viewInternal', 'addInternalNote', 'selfAssign', 'assign', 'work', 'close', 'reopen'] as $ability) {
            $this->assertFalse($this->can($owner, $ability, $ticket), "El cliente no debe poder '$ability'");
        }
    }

    public function test_cualquier_usuario_puede_listar_y_crear(): void
    {
        $user = $this->makeUser();

        $this->assertTrue(Gate::forUser($user)->allows('viewAny', Ticket::class));
        $this->assertTrue(Gate::forUser($user)->allows('create', Ticket::class));
    }

    public function test_calificar_solo_resuelto_y_una_vez(): void
    {
        $owner = $this->makeUser();

        $this->assertFalse($this->can($owner, 'rate', $this->ticketOf($owner, ['status' => TicketStatus::InProgress])));
        $this->assertFalse($this->can($owner, 'rate', $this->ticketOf($owner, ['status' => TicketStatus::Closed])));
        $this->assertTrue($this->can($owner, 'rate', $this->ticketOf($owner, ['status' => TicketStatus::Resolved])));
        $this->assertFalse($this->can($owner, 'rate', $this->ticketOf($owner, ['status' => TicketStatus::Resolved, 'rating' => 4])));
    }

    public function test_ticket_cerrado_no_admite_respuestas_de_nadie(): void
    {
        $owner = $this->makeUser();
        $ticket = $this->ticketOf($owner, ['status' => TicketStatus::Closed, 'assigned_to' => ($agent = $this->agent())->id]);

        $this->assertFalse($this->can($owner, 'reply', $ticket));
        $this->assertFalse($this->can($agent, 'reply', $ticket));
        $this->assertFalse($this->can($this->manager(), 'reply', $ticket));
        $this->assertFalse($this->can($agent, 'addInternalNote', $ticket));
    }

    // ---------- Agente ----------

    public function test_agente_ve_todo_pero_trabaja_solo_lo_suyo(): void
    {
        $client = $this->makeUser();
        $agent = $this->agent();
        $mine = $this->ticketOf($client, ['assigned_to' => $agent->id, 'status' => TicketStatus::Assigned]);
        $others = $this->ticketOf($client, ['assigned_to' => $this->agent()->id, 'status' => TicketStatus::Assigned]);

        $this->assertTrue($this->can($agent, 'view', $mine));
        $this->assertTrue($this->can($agent, 'view', $others));
        $this->assertTrue($this->can($agent, 'viewInternal', $others));

        foreach (['work', 'close', 'reply'] as $ability) {
            $this->assertTrue($this->can($agent, $ability, $mine), "El asignado debe poder '$ability'");
            $this->assertFalse($this->can($agent, $ability, $others), "Un no asignado no debe poder '$ability'");
        }
        $this->assertTrue($this->can($agent, 'addInternalNote', $others));
    }

    public function test_agente_sin_asignar_no_responde_pero_si_puede_tomarlo(): void
    {
        $agent = $this->agent();
        $ticket = $this->ticketOf($this->makeUser());

        $this->assertFalse($this->can($agent, 'reply', $ticket));
        $this->assertFalse($this->can($agent, 'work', $ticket));
        $this->assertTrue($this->can($agent, 'selfAssign', $ticket));
    }

    public function test_no_se_puede_tomar_un_ticket_ya_asignado_ni_cerrado(): void
    {
        $agent = $this->agent();
        $client = $this->makeUser();

        $this->assertFalse($this->can($agent, 'selfAssign', $this->ticketOf($client, ['assigned_to' => $this->agent()->id])));
        $this->assertFalse($this->can($agent, 'selfAssign', $this->ticketOf($client, ['status' => TicketStatus::Closed])));
    }

    public function test_agente_no_atiende_su_propio_ticket(): void
    {
        $agent = $this->agent();
        $own = $this->ticketOf($agent, ['assigned_to' => $agent->id, 'status' => TicketStatus::InProgress]);

        $this->assertTrue($this->can($agent, 'view', $own));
        $this->assertTrue($this->can($agent, 'reply', $own), 'Como cliente puede responder su propio ticket');

        foreach (['viewInternal', 'addInternalNote', 'selfAssign', 'work', 'close'] as $ability) {
            $this->assertFalse($this->can($agent, $ability, $own), "El agente no debe poder '$ability' sobre su propio ticket");
        }
    }

    public function test_agente_no_reasigna_ni_reabre(): void
    {
        $agent = $this->agent();
        $ticket = $this->ticketOf($this->makeUser(), ['assigned_to' => $agent->id, 'status' => TicketStatus::Resolved]);

        $this->assertFalse($this->can($agent, 'assign', $ticket));
        $this->assertFalse($this->can($agent, 'reopen', $ticket));
    }

    public function test_los_permisos_de_reportes_y_ajustes_no_dan_acceso_a_tickets(): void
    {
        $user = $this->withPermissions($this->makeUser(), [SupportPermission::REPORTS, SupportPermission::SETTINGS]);
        $ticket = $this->ticketOf($this->makeUser());

        foreach (['view', 'viewInternal', 'reply', 'selfAssign', 'work'] as $ability) {
            $this->assertFalse($this->can($user, $ability, $ticket), "Reportes/ajustes no deben dar '$ability'");
        }
    }

    // ---------- Supervisor ----------

    public function test_supervisor_opera_tickets_ajenos(): void
    {
        $manager = $this->manager();
        $ticket = $this->ticketOf($this->makeUser(), ['assigned_to' => $this->agent()->id, 'status' => TicketStatus::Resolved]);

        foreach (['view', 'viewInternal', 'reply', 'work', 'close', 'assign', 'reopen', 'addInternalNote'] as $ability) {
            $this->assertTrue($this->can($manager, $ability, $ticket), "El supervisor debe poder '$ability'");
        }
    }

    public function test_supervisor_tampoco_opera_su_propio_ticket(): void
    {
        $manager = $this->manager();
        $own = $this->ticketOf($manager, ['status' => TicketStatus::Resolved]);

        foreach (['work', 'assign', 'reopen', 'close', 'viewInternal', 'addInternalNote', 'selfAssign'] as $ability) {
            $this->assertFalse($this->can($manager, $ability, $own), "El supervisor no debe poder '$ability' sobre su propio ticket");
        }
        $this->assertTrue($this->can($manager, 'view', $own));
        $this->assertTrue($this->can($manager, 'reply', $own));
    }

    public function test_supervisor_no_reasigna_ni_trabaja_un_ticket_cerrado(): void
    {
        $manager = $this->manager();
        $closed = $this->ticketOf($this->makeUser(), ['status' => TicketStatus::Closed]);

        $this->assertFalse($this->can($manager, 'assign', $closed));
        $this->assertFalse($this->can($manager, 'work', $closed));
        $this->assertTrue($this->can($manager, 'reopen', $closed));
    }

    public function test_reabrir_solo_aplica_a_resuelto_o_cerrado(): void
    {
        $manager = $this->manager();
        $client = $this->makeUser();

        $this->assertFalse($this->can($manager, 'reopen', $this->ticketOf($client, ['status' => TicketStatus::InProgress])));
        $this->assertTrue($this->can($manager, 'reopen', $this->ticketOf($client, ['status' => TicketStatus::Resolved])));
    }

    // ---------- Permisos por rol ----------

    public function test_el_permiso_tambien_funciona_a_traves_de_un_rol(): void
    {
        $role = Role::create(['name' => 'Soporte demo', 'guard_name' => 'web']);
        $permission = Permission::firstOrCreate(['name' => SupportPermission::AGENT, 'guard_name' => 'web']);
        $role->givePermissionTo($permission);

        $user = $this->makeUser();
        $user->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertTrue(TicketPolicy::isAgent($user->fresh()));
        $this->assertFalse(TicketPolicy::isManager($user->fresh()));
    }
}
