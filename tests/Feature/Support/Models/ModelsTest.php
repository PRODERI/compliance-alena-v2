<?php

namespace Tests\Feature\Support\Models;

use App\Enums\Support\CloseReason;
use App\Enums\Support\SupportPermission;
use App\Enums\Support\TicketPriority;
use App\Enums\Support\TicketStatus;
use App\Models\Support\Attachment;
use App\Models\Support\AttentionLog;
use App\Models\Support\CannedResponse;
use App\Models\Support\Category;
use App\Models\Support\Event;
use App\Models\Support\Message;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SupportTestCase;

class ModelsTest extends SupportTestCase
{
    /** @param  array<mixed>  $state */
    private function ticketFor(User $user, array $state = []): Ticket
    {
        $ticket = new Ticket([
            'requester_id' => $user->id, 'category_id' => $this->category->id,
            'subject' => 'Asunto', 'description' => 'Descripción suficientemente larga',
        ]);
        $ticket->save();
        $ticket->forceFill($state)->save();

        return $ticket->fresh();
    }

    // ---------- Esquema ----------

    public function test_las_ocho_tablas_existen(): void
    {
        foreach ([
            'support_categories', 'support_settings', 'support_tickets', 'support_ticket_messages',
            'support_ticket_attachments', 'support_ticket_events', 'support_attention_log', 'support_canned_responses',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), $table);
        }
    }

    public function test_el_ticket_nace_abierto_y_sin_prioridad(): void
    {
        $ticket = $this->ticketFor($this->makeUser());

        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->priority);
        $this->assertNull($ticket->assigned_to);
        $this->assertSame(0, $ticket->reopened_count);
    }

    // ---------- Enums ----------

    public function test_enums_tienen_etiquetas_en_espanol(): void
    {
        $this->assertSame('En espera del cliente', TicketStatus::WaitingCustomer->label());
        $this->assertSame('Urgente', TicketPriority::Urgent->label());
        $this->assertSame('Spam', CloseReason::Spam->label());
        $this->assertCount(6, TicketStatus::cases());
        $this->assertSame(['low', 'medium', 'high', 'urgent'], TicketPriority::values());
        $this->assertNotContains(TicketStatus::Resolved, TicketStatus::active());
        $this->assertNotContains(TicketStatus::Closed, TicketStatus::active());
    }

    public function test_permisos_del_modulo(): void
    {
        $this->assertSame(['support.agent', 'support.manage', 'support.reports', 'support.settings'], SupportPermission::all());
    }

    // ---------- Protección contra mass-assignment ----------

    public function test_estado_asignacion_y_fechas_no_se_llenan_en_masa(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $this->expectException(MassAssignmentException::class);

        $ticket = Ticket::create([
            'requester_id' => $user->id, 'category_id' => $this->category->id,
            'subject' => 'Asunto', 'description' => 'Descripción suficientemente larga',
            // Intentos de manipulación:
            'status' => 'closed', 'priority' => 'urgent', 'assigned_to' => $other->id,
            'rating' => 5, 'closed_at' => now(), 'closed_by' => $other->id, 'reopened_count' => 9,
        ])->fresh();

        $this->assertSame(TicketStatus::Open, $ticket->status);
        $this->assertNull($ticket->priority);
        $this->assertNull($ticket->assigned_to);
        $this->assertNull($ticket->rating);
        $this->assertNull($ticket->closed_at);
        $this->assertSame(0, $ticket->reopened_count);
    }

    public function test_force_fill_si_cambia_estado_y_prioridad_con_sus_enums(): void
    {
        $ticket = $this->ticketFor($this->makeUser());
        $ticket->forceFill(['status' => TicketStatus::Resolved, 'priority' => TicketPriority::High])->save();

        $this->assertSame(TicketStatus::Resolved, $ticket->fresh()->status);
        $this->assertSame(TicketPriority::High, $ticket->fresh()->priority);
        $this->assertTrue($ticket->fresh()->isResolved());
    }

    // ---------- Relaciones y alcances ----------

    public function test_relaciones_del_ticket(): void
    {
        $client = $this->makeUser();
        $agent = $this->makeUser();
        $ticket = $this->ticketFor($client, ['assigned_to' => $agent->id]);

        $message = Message::create(['ticket_id' => $ticket->id, 'author_id' => $client->id, 'body' => 'Hola', 'is_internal' => false]);
        Attachment::create(['ticket_id' => $ticket->id, 'message_id' => $message->id, 'disk' => 'local', 'path' => 'x', 'original_name' => 'x.pdf', 'size' => 1]);
        Event::create(['ticket_id' => $ticket->id, 'actor_id' => $client->id, 'type' => 'created']);

        $this->assertTrue($ticket->requester->is($client));
        $this->assertTrue($ticket->agent->is($agent));
        $this->assertTrue($ticket->category->is($this->category));
        $this->assertCount(1, $ticket->messages);
        $this->assertCount(1, $ticket->attachments);
        $this->assertCount(1, $ticket->events);
        $this->assertTrue($message->author->is($client));
        $this->assertCount(1, $message->attachments);
        $this->assertTrue($ticket->events->first()->actor->is($client));
        $this->assertFalse($message->is_internal);
    }

    public function test_alcances_owned_unassigned_assigned_y_active(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $agent = $this->makeUser();

        $own = $this->ticketFor($a);
        $assigned = $this->ticketFor($b, ['assigned_to' => $agent->id, 'status' => TicketStatus::Assigned]);
        $closed = $this->ticketFor($b, ['status' => TicketStatus::Closed]);
        $resolved = $this->ticketFor($b, ['status' => TicketStatus::Resolved]);

        $this->assertEquals([$own->id], Ticket::ownedBy($a)->pluck('id')->all());
        $this->assertEquals([$own->id], Ticket::ownedBy($a->id)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$own->id, $resolved->id], Ticket::unassigned()->pluck('id')->all());
        $this->assertEquals([$assigned->id], Ticket::assignedTo($agent)->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$own->id, $assigned->id], Ticket::active()->pluck('id')->all());
        $this->assertNotContains($closed->id, Ticket::active()->pluck('id')->all());
    }

    public function test_helpers_del_ticket(): void
    {
        $owner = $this->makeUser();
        $ticket = $this->ticketFor($owner, ['status' => TicketStatus::Closed]);

        $this->assertTrue($ticket->isClosed());
        $this->assertTrue($ticket->isRequester($owner));
        $this->assertFalse($ticket->isRequester($this->makeUser()));
    }

    public function test_ticket_relacionado(): void
    {
        $user = $this->makeUser();
        $old = $this->ticketFor($user, ['status' => TicketStatus::Closed]);
        $new = Ticket::create([
            'requester_id' => $user->id, 'category_id' => $this->category->id,
            'subject' => 'Sigue el problema', 'description' => 'Descripción suficientemente larga',
            'related_ticket_id' => $old->id,
        ]);

        $this->assertTrue($new->related->is($old));
    }

    // ---------- Categorías, respuestas rápidas, registro de atención ----------

    public function test_categorias_activas_ordenadas_y_campos_json(): void
    {
        Category::create(['name' => 'B', 'active' => true, 'sort_order' => 2]);
        Category::create(['name' => 'A', 'active' => true, 'sort_order' => 1]);
        Category::create(['name' => 'Inactiva', 'active' => false, 'sort_order' => 0]);

        $names = Category::active()->pluck('name')->all();

        // Orden por sort_order y luego nombre; la base (orden 0) va primero y la inactiva no aparece.
        $this->assertSame(['Error en la plataforma', 'A', 'B'], $names);
        $this->assertIsArray($this->category->fresh()->form_fields);
        $this->assertSame('screen', $this->category->fresh()->form_fields[0]['key']);
    }

    public function test_respuestas_rapidas_y_registro_de_atencion(): void
    {
        $agent = $this->makeUser();
        $ticket = $this->ticketFor($this->makeUser());

        $canned = CannedResponse::create(['title' => 'Saludo', 'body' => 'Hola', 'created_by' => $agent->id]);
        $this->assertTrue($canned->fresh()->active, 'Una respuesta rápida nueva queda activa por defecto.');

        $log = AttentionLog::create([
            'ticket_id' => $ticket->id, 'agent_id' => $agent->id, 'category_id' => $this->category->id,
            'priority' => 'high', 'minutes_to_first_response' => 30, 'minutes_to_resolution' => 600,
            'first_response_sla_met' => true, 'resolution_sla_met' => false, 'resolved_at' => now(),
        ])->fresh();

        $this->assertTrue($log->first_response_sla_met);
        $this->assertFalse($log->resolution_sla_met);
        $this->assertTrue($log->agent->is($agent));
        $this->assertTrue($log->ticket->is($ticket));
        $this->assertTrue($log->category->is($this->category));
    }

    // ---------- Ajustes ----------

    public function test_ajustes_usan_valores_por_defecto_y_se_pueden_cambiar(): void
    {
        $this->assertEquals(3, Setting::get('reopen_window_days'));
        $this->assertSame('08:00', Setting::get('business_hours_start'));
        $this->assertSame('fallback', Setting::get('clave_inexistente', 'fallback'));
        $this->assertNull(Setting::get('clave_inexistente'));

        Setting::set('reopen_window_days', 7);
        $this->assertEquals(7, Setting::get('reopen_window_days'));

        Setting::set('reopen_window_days', 5); // la caché se invalida al guardar
        $this->assertEquals(5, Setting::get('reopen_window_days'));
        $this->assertSame(1, Setting::where('key', 'reopen_window_days')->count());
    }

    public function test_un_valor_por_defecto_del_modulo_gana_al_default_del_llamador(): void
    {
        // Antes un segundo argumento ignoraba los valores por defecto del módulo.
        $this->assertEquals(3, Setting::get('reopen_window_days', 99));
    }

    // ---------- Integridad referencial (más estricta en MySQL) ----------

    public function test_borrar_un_ticket_borra_sus_archivos_y_dependientes(): void
    {
        Storage::fake('local');
        $ticket = $this->ticketFor($this->makeUser());
        Storage::disk('local')->put('support/tickets/'.$ticket->id.'/f.pdf', 'x');
        Message::create(['ticket_id' => $ticket->id, 'body' => 'x']);

        $ticket->delete();

        $this->assertSame([], Storage::disk('local')->allFiles());

        // La cascada depende de las llaves foráneas, que solo aplica MySQL.
        if ($this->usingMysql()) {
            $this->assertSame(0, Message::count());
        }
    }

    public function test_el_agente_asignado_se_libera_si_se_borra_su_usuario(): void
    {
        $agent = $this->makeUser();
        $ticket = $this->ticketFor($this->makeUser(), ['assigned_to' => $agent->id]);

        $agent->delete();

        if ($this->usingMysql()) {
            $this->assertNull($ticket->fresh()->assigned_to);
        } else {
            $this->markTestSkipped('SQLite de pruebas no aplica llaves foráneas.');
        }
    }

    public function test_no_se_borra_una_categoria_con_tickets_en_mysql(): void
    {
        $this->ticketFor($this->makeUser());

        if (! $this->usingMysql()) {
            $this->markTestSkipped('SQLite de pruebas no aplica llaves foráneas.');
        }

        $this->expectException(QueryException::class);
        $this->category->delete();
    }
}
