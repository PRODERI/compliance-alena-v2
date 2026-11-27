<?php

namespace Tests\Feature\Support\Notifications;

use App\Enums\Support\CloseReason;
use App\Enums\Support\SupportPermission;
use App\Enums\Support\TicketStatus;
use App\Mail\Support\TicketMail;
use App\Models\Role;
use App\Models\Support\Message;
use App\Models\Support\Ticket;
use App\Models\User;
use App\Services\Support\TicketNotificationService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Support\Services\ServiceTestCase;

class TicketNotificationServiceTest extends ServiceTestCase
{
    private const EVIL = "Hola\r\nBcc: x@y.com <script>alert(1)</script>";

    private TicketNotificationService $service;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->useUrl('https://soporte.example.test');
        $this->service = new TicketNotificationService;
        $this->client = $this->makeUser();
    }

    private function useUrl(string $url): void
    {
        config(['app.url' => $url]);
        url()->forceRootUrl($url);
    }

    /** @param  array<mixed>  $state */
    private function ticket(array $state = [], ?User $requester = null): Ticket
    {
        return $this->makeTicket($requester ?? $this->client, $state);
    }

    /** @return array<string, TicketMail> correo => mailable encolado */
    private function sent(): array
    {
        $out = [];
        foreach (Mail::queued(TicketMail::class) as $mail) {
            $out[$mail->to[0]['address']] = $mail;
        }

        return $out;
    }

    /** @param  array<mixed>  $users */
    private function assertSentOnly(array $users): void
    {
        $expected = collect($users)->map(fn (User $u) => $u->email)->sort()->values()->all();
        $actual = collect(array_keys($this->sent()))->sort()->values()->all();
        $this->assertSame($expected, $actual);
        Mail::assertQueuedCount(count($users));
    }

    private function body(TicketMail $mail): string
    {
        return $mail->render();
    }

    // ---------- Destinatarios ----------

    public function test_ticket_created_va_solo_al_solicitante(): void
    {
        $this->makeAgent();
        $ticket = $this->ticket();

        $this->service->ticketCreated($ticket);

        $this->assertSentOnly([$this->client]);
        $mail = $this->sent()[$this->client->email];
        $this->assertSame("[{$ticket->code}] Recibimos tu solicitud", $mail->envelope()->subject);
        $this->assertStringContainsString($ticket->code, $this->body($mail));
        $this->assertStringContainsString('No carga la pantalla', $this->body($mail));
        $this->assertSame("https://soporte.example.test/soporte/{$ticket->id}", $mail->actionUrl);
    }

    public function test_new_unassigned_incluye_descripcion_solicitante_y_campos_adicionales(): void
    {
        $agent = $this->makeAgent();
        $this->category->forceFill(['form_fields' => [['key' => 'screen', 'label' => 'Pantalla donde ocurrió', 'type' => 'text']]])->save();
        $ticket = $this->ticket();
        $ticket->forceFill([
            'description' => 'Al intentar descargar los documentos adjuntos aparece una hoja en blanco con un mensaje de error.',
            'extra_data' => ['screen' => 'Detalle de solicitud', 'vacio' => ''],
        ])->save();

        $this->service->newUnassigned($ticket->fresh());

        $mail = $this->sent()[$agent->email];
        $html = $this->body($mail);
        $this->assertStringContainsString('Solicitante: '.$this->client->fullName(), $html);
        $this->assertStringContainsString('Pantalla donde ocurrió: Detalle de solicitud', $html);
        $this->assertStringContainsString('Lo que solicita:', $html);
        $this->assertStringContainsString('hoja en blanco con un mensaje de error', $html);
        $this->assertStringNotContainsString('vacio', $html);
    }

    public function test_new_unassigned_recorta_una_descripcion_muy_larga(): void
    {
        $agent = $this->makeAgent();
        $ticket = $this->ticket();
        $ticket->forceFill(['description' => str_repeat('palabra ', 400)])->save();

        $this->service->newUnassigned($ticket->fresh());

        $html = $this->body($this->sent()[$agent->email]);
        $this->assertLessThan(1500, substr_count($html, 'palabra') * 8);
        $this->assertStringContainsString('...', $html);
    }

    public function test_enlaces_usan_app_url_y_no_el_host_de_la_peticion(): void
    {
        url()->forceRootUrl('https://evil.example.test');
        $ticket = $this->ticket();

        $this->service->ticketCreated($ticket);

        $this->assertSame("https://soporte.example.test/soporte/{$ticket->id}", $this->sent()[$this->client->email]->actionUrl);
    }

    public function test_new_unassigned_va_a_agentes_y_supervisores_menos_el_solicitante(): void
    {
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $onlyManage = $this->withPermissions($this->makeUser(), [SupportPermission::MANAGE]);
        $requesterAgent = $this->makeAgent();
        $reports = $this->withPermissions($this->makeUser(), [SupportPermission::REPORTS, SupportPermission::SETTINGS]);
        $this->makeUser();
        $ticket = $this->ticket([], $requesterAgent);

        $this->service->newUnassigned($ticket);

        $this->assertSentOnly([$agent, $manager, $onlyManage]);
        $mail = $this->sent()[$agent->email];
        $this->assertStringContainsString('Error en la plataforma', $this->body($mail));
        $this->assertSame("https://soporte.example.test/soporte/admin/ticket/{$ticket->id}", $mail->actionUrl);
        $this->assertArrayNotHasKey($reports->email, $this->sent());
    }

    public function test_permiso_por_rol_tambien_recibe(): void
    {
        $role = Role::create(['name' => 'mesa', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => SupportPermission::AGENT, 'guard_name' => 'web']));
        $viaRole = $this->makeUser();
        $viaRole->assignRole($role);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $direct = $this->makeAgent();

        $this->service->newUnassigned($this->ticket());

        $this->assertSentOnly([$viaRole->fresh(), $direct]);
    }

    public function test_permiso_inexistente_en_la_base_no_rompe(): void
    {
        $this->service->newUnassigned($this->ticket());
        $this->service->tooManyReopens($this->ticket());
        $this->service->unassignedEscalation(collect([$this->ticket()]));

        Mail::assertNothingQueued();
    }

    public function test_si_solo_existe_uno_de_los_permisos_se_usa(): void
    {
        $manager = $this->withPermissions($this->makeUser(), [SupportPermission::MANAGE]);

        $this->service->newUnassigned($this->ticket());

        $this->assertSentOnly([$manager]);
    }

    public function test_ticket_assigned_nunca_nombra_al_agente(): void
    {
        $agent = $this->makeAgent();
        $agent->forceFill(['name' => 'Marta Gómez'])->save();

        $this->service->ticketAssigned($this->ticket(['assigned_to' => $agent->id, 'status' => TicketStatus::Assigned]));
        $this->assertSentOnly([$this->client]);
        $body = $this->body($this->sent()[$this->client->email]);
        $this->assertStringNotContainsString('Marta', $body);
        $this->assertStringContainsString('Un agente de soporte', $body);

        Mail::fake();
        $this->service->ticketAssigned($this->ticket());
        $this->assertSentOnly([$this->client]);
        $this->assertStringContainsString('Un agente de soporte', $this->body($this->sent()[$this->client->email]));
    }

    public function test_status_changed_muestra_etiquetas_y_pide_respuesta_si_espera_al_cliente(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::InProgress]);
        $this->service->statusChanged($ticket, TicketStatus::Assigned);

        $this->assertSentOnly([$this->client]);
        $body = $this->body($this->sent()[$this->client->email]);
        $this->assertStringContainsString('Asignado', $body);
        $this->assertStringContainsString('En proceso', $body);
        $this->assertStringNotContainsString('Necesitamos tu respuesta', $body);

        Mail::fake();
        $this->service->statusChanged($this->ticket(['status' => TicketStatus::WaitingCustomer]), TicketStatus::InProgress);
        $this->assertStringContainsString('Necesitamos tu respuesta', $this->body($this->sent()[$this->client->email]));
    }

    public function test_new_reply_del_cliente_va_al_agente_asignado(): void
    {
        $agent = $this->makeAgent();
        $this->makeAgent();
        $ticket = $this->ticket(['assigned_to' => $agent->id]);
        $message = Message::create(['ticket_id' => $ticket->id, 'author_id' => $this->client->id, 'body' => 'Sigue fallando', 'is_internal' => false]);

        $this->service->newReply($ticket, $message);

        $this->assertSentOnly([$agent]);
        $mail = $this->sent()[$agent->email];
        $this->assertSame('Sigue fallando', $mail->quote);
        $this->assertStringContainsString('Sigue fallando', $this->body($mail));
        $this->assertSame("https://soporte.example.test/soporte/admin/ticket/{$ticket->id}", $mail->actionUrl);
    }

    public function test_new_reply_del_cliente_sin_agente_no_envia(): void
    {
        $this->makeAgent();
        $ticket = $this->ticket();
        $message = Message::create(['ticket_id' => $ticket->id, 'author_id' => $this->client->id, 'body' => 'Hola', 'is_internal' => false]);

        $this->service->newReply($ticket, $message);

        Mail::assertNothingQueued();
    }

    public function test_new_reply_del_equipo_va_al_solicitante(): void
    {
        $agent = $this->makeAgent();
        $ticket = $this->ticket(['assigned_to' => $agent->id]);
        $message = Message::create(['ticket_id' => $ticket->id, 'author_id' => $agent->id, 'body' => 'Prueba de nuevo', 'is_internal' => false]);

        $this->service->newReply($ticket, $message);

        $this->assertSentOnly([$this->client]);
        $this->assertSame("https://soporte.example.test/soporte/{$ticket->id}", $this->sent()[$this->client->email]->actionUrl);
    }

    public function test_new_reply_interna_no_envia_nada_y_no_filtra_el_texto(): void
    {
        $agent = $this->makeAgent();
        $ticket = $this->ticket(['assigned_to' => $agent->id]);
        $note = Message::create(['ticket_id' => $ticket->id, 'author_id' => $agent->id, 'body' => 'NOTA-INTERNA-SECRETA', 'is_internal' => true]);
        $noteFromClientSide = Message::create(['ticket_id' => $ticket->id, 'author_id' => $this->client->id, 'body' => 'NOTA-INTERNA-SECRETA', 'is_internal' => true]);

        $this->service->newReply($ticket, $note);
        $this->service->newReply($ticket, $noteFromClientSide);
        Mail::assertNothingQueued();

        $this->runAll($ticket->fresh());
        foreach ($this->allQueued() as $mail) {
            $this->assertStringNotContainsString('NOTA-INTERNA-SECRETA', $this->body($mail));
        }
    }

    public function test_extracto_recortado_a_600_caracteres(): void
    {
        $agent = $this->makeAgent();
        $ticket = $this->ticket(['assigned_to' => $agent->id]);
        $message = Message::create(['ticket_id' => $ticket->id, 'author_id' => $agent->id, 'body' => str_repeat('a', 2000), 'is_internal' => false]);

        $this->service->newReply($ticket, $message);

        $quote = $this->sent()[$this->client->email]->quote;
        $this->assertSame(Str::limit(str_repeat('a', 2000), 600), $quote);
        $this->assertLessThanOrEqual(603, mb_strlen($quote));
    }

    public function test_ticket_resolved_incluye_fecha_limite_en_la_zona_de_la_app(): void
    {
        config(['app.timezone' => 'America/Bogota']);
        $ticket = $this->ticket(['status' => TicketStatus::Resolved, 'closes_at' => '2026-12-01 15:30:00']);
        $expected = $ticket->closes_at->copy()->timezone('America/Bogota')->format('d/m/Y H:i');

        $this->service->ticketResolved($ticket);

        $this->assertSentOnly([$this->client]);
        $body = $this->body($this->sent()[$this->client->email]);
        $this->assertStringContainsString($expected, $body);
        $this->assertStringContainsString('reabrirá automáticamente', $body);
        $this->assertStringContainsString('calificar', $body);
    }

    public function test_ticket_reopened_va_al_agente_asignado_o_a_todo_el_equipo(): void
    {
        $agent = $this->makeAgent();
        $other = $this->makeAgent();

        $this->service->ticketReopened($this->ticket(['assigned_to' => $agent->id, 'reopened_count' => 2]));
        $this->assertSentOnly([$agent]);
        $this->assertStringContainsString('Reaperturas: 2', $this->body($this->sent()[$agent->email]));

        Mail::fake();
        $this->service->ticketReopened($this->ticket(['reopened_count' => 1]));
        $this->assertSentOnly([$agent, $other]);
    }

    public function test_ticket_closed_texto_segun_motivo(): void
    {
        $cases = [
            'auto_timeout' => 'venció el plazo',
            'spam' => 'spam',
            'duplicate' => 'otro ticket',
            'admin' => 'equipo de soporte',
            null => 'fue cerrado.',
        ];

        foreach ($cases as $reason => $text) {
            Mail::fake();
            $ticket = $this->ticket(['status' => TicketStatus::Closed, 'close_reason' => $reason]);
            $this->service->ticketClosed($ticket);

            $this->assertSentOnly([$this->client]);
            $body = $this->body($this->sent()[$this->client->email]);
            $this->assertStringContainsString($text, $body, "motivo {$reason}");
            $this->assertStringContainsString('nuevo ticket relacionado', $body);
        }
        $this->assertSame('auto_timeout', CloseReason::AutoTimeout->value);
    }

    public function test_close_reminder_indica_la_fecha_de_cierre(): void
    {
        $ticket = $this->ticket(['status' => TicketStatus::Resolved, 'closes_at' => '2026-12-01 15:30:00']);

        $this->service->closeReminder($ticket);

        $this->assertSentOnly([$this->client]);
        $this->assertStringContainsString('01/12/2026 15:30', $this->body($this->sent()[$this->client->email]));
    }

    public function test_too_many_reopens_solo_supervisores_menos_el_solicitante(): void
    {
        $this->makeAgent();
        $manager = $this->makeManager();
        $requesterManager = $this->makeManager();

        $this->service->tooManyReopens($this->ticket(['reopened_count' => 5], $requesterManager));

        $this->assertSentOnly([$manager]);
    }

    // ---------- Resúmenes ----------

    public function test_unassigned_escalation_solo_supervisores_y_excluye_sus_propios_tickets(): void
    {
        $this->makeAgent();
        $m1 = $this->makeManager();
        $m2 = $this->makeManager();
        $mine = $this->ticket([], $m1);
        $other = $this->ticket();

        $this->service->unassignedEscalation(collect([$mine, $other]));

        $this->assertSentOnly([$m1, $m2]);
        $this->assertStringNotContainsString($mine->code, $this->body($this->sent()[$m1->email]));
        $this->assertStringContainsString($other->code, $this->body($this->sent()[$m1->email]));
        $this->assertStringContainsString($mine->code, $this->body($this->sent()[$m2->email]));
    }

    public function test_resumen_sin_tickets_tras_excluir_no_envia_a_ese_usuario(): void
    {
        $manager = $this->makeManager();
        $other = $this->makeManager();

        $this->service->unassignedEscalation(collect([$this->ticket([], $manager)]));

        $this->assertSentOnly([$other]);

        Mail::fake();
        $this->service->unassignedEscalation(collect());
        Mail::assertNothingQueued();
    }

    public function test_unassigned_digest_y_orphaned_van_a_agentes_y_supervisores(): void
    {
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $this->withPermissions($this->makeUser(), [SupportPermission::REPORTS]);
        $tickets = collect([$this->ticket(), $this->ticket()]);

        $this->service->unassignedDigest($tickets);
        $this->assertSentOnly([$agent, $manager]);

        Mail::fake();
        $this->service->ticketsOrphaned($tickets);
        $this->assertSentOnly([$agent, $manager]);
        $this->assertStringContainsString($tickets[0]->code, $this->body($this->sent()[$agent->email]));
    }

    public function test_resumen_con_mas_de_50_tickets_lista_50_y_cuenta_el_resto(): void
    {
        $agent = $this->makeAgent();
        $tickets = collect(range(1, 55))->map(fn () => $this->ticket());

        $this->service->unassignedDigest($tickets);

        $lines = $this->sent()[$agent->email]->lines;
        $this->assertCount(1 + 50 + 1, $lines);
        $this->assertSame('y 5 más', end($lines));
        $this->assertStringContainsString($tickets[49]->code, implode("\n", $lines));
        $this->assertStringNotContainsString($tickets[50]->code.':', implode("\n", $lines));
    }

    // ---------- Robustez y seguridad ----------

    public function test_usuarios_sin_correo_se_omiten_y_duplicados_se_deduplican(): void
    {
        $noEmail = $this->makeAgent();
        $noEmail->forceFill(['email' => ''])->save();
        $a = $this->makeAgent();
        $b = $this->makeAgent();

        // Dos usuarios con el mismo correo (solo difieren en mayúsculas) únicamente pueden existir en SQLite:
        // MySQL compara sin distinguir mayúsculas y su índice único lo impide.
        if (! $this->usingMysql()) {
            $b->forceFill(['email' => strtoupper($a->email)])->save();
        }

        $this->service->newUnassigned($this->ticket());

        Mail::assertQueuedCount($this->usingMysql() ? 2 : 1);
    }

    public function test_solicitante_inexistente_o_sin_correo_no_lanza(): void
    {
        $ticket = $this->ticket();
        $this->client->forceFill(['email' => ''])->save();

        $this->service->ticketCreated($ticket->fresh());
        $this->service->ticketClosed($ticket->fresh());

        // Un solicitante que no existe solo es posible sin llaves foráneas (SQLite de pruebas).
        if (! $this->usingMysql()) {
            $ghost = $this->ticket(['requester_id' => (string) Str::uuid()]);
            $this->service->ticketResolved($ghost);
        }

        Mail::assertNothingQueued();
    }

    public function test_un_fallo_con_un_destinatario_no_impide_los_demas_ni_lanza(): void
    {
        $a = $this->makeAgent();
        $b = $this->makeAgent();
        $c = $this->makeAgent();
        $queued = [];

        Mail::shouldReceive('to')->andReturnUsing(function ($email) use ($b, &$queued) {
            if ($email === $b->email) {
                throw new RuntimeException('SMTP caído');
            }

            return new class($email, $queued)
            {
                /** @param  array<mixed>  $queued */
                public function __construct(private string $email, public array &$queued) {}

                public function queue(mixed $mail): void
                {
                    $this->queued[] = $this->email;
                }
            };
        });

        $this->service->newUnassigned($this->ticket());

        $this->assertEqualsCanonicalizing([$a->email, $c->email], $queued);
    }

    public function test_un_fallo_inesperado_en_cualquier_metodo_no_se_propaga(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('boom'));
        $this->makeAgent();
        $ticket = $this->ticket();

        $this->runAll($ticket);

        $this->addToAssertionCount(1);
    }

    public function test_asunto_solo_codigo_y_frase_fija_y_texto_malicioso_escapado_en_el_cuerpo(): void
    {
        $agent = $this->makeAgent();
        $manager = $this->makeManager();
        $ticket = $this->ticket([
            'subject' => self::EVIL,
            'assigned_to' => $agent->id,
            'status' => TicketStatus::Closed,
            'close_reason' => 'admin',
            'closes_at' => '2026-12-01 15:30:00',
            'reopened_count' => 3,
        ]);
        $ticket->forceFill(['subject' => self::EVIL])->save();
        $ticket = $ticket->fresh();

        $this->runAll($ticket);
        $this->service->unassignedDigest(collect([$ticket]));

        $mails = $this->allQueued();
        $this->assertNotEmpty($mails);
        foreach ($mails as $mail) {
            $subject = $mail->envelope()->subject;
            $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $subject);
            $this->assertStringNotContainsString('Bcc', $subject);
            $this->assertStringNotContainsString('script', $subject);
            $this->assertStringNotContainsString('x@y.com', $subject);
            $this->assertMatchesRegularExpression('/^(\['.preg_quote($ticket->code, '/').'\]|\[Soporte\]) [\p{L} ]+$/u', $subject);

            $body = $this->body($mail);
            $this->assertStringNotContainsString('<script>alert(1)</script>', $body);
            $this->assertSame([], $mail->bcc);
        }

        $creation = collect($mails)->first(fn ($m) => str_contains($m->subjectLine, 'Recibimos'));
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $this->body($creation));
    }

    public function test_enlaces_usan_la_url_configurada(): void
    {
        $this->useUrl('https://otro.example.org');
        $agent = $this->makeAgent();
        $ticket = $this->ticket(['assigned_to' => $agent->id]);

        $this->service->ticketCreated($ticket);
        $this->service->ticketReopened($ticket);

        $this->assertSame("https://otro.example.org/soporte/{$ticket->id}", $this->sent()[$this->client->email]->actionUrl);
        $this->assertSame("https://otro.example.org/soporte/admin/ticket/{$ticket->id}", $this->sent()[$agent->email]->actionUrl);
    }

    /** Ejecuta todos los métodos que reciben un ticket, más un mensaje del cliente. */
    private function runAll(Ticket $ticket): void
    {
        $this->service->ticketCreated($ticket);
        $this->service->newUnassigned($ticket);
        $this->service->ticketAssigned($ticket);
        $this->service->statusChanged($ticket, TicketStatus::Open);
        $this->service->ticketResolved($ticket);
        $this->service->ticketReopened($ticket);
        $this->service->ticketClosed($ticket);
        $this->service->closeReminder($ticket);
        $this->service->tooManyReopens($ticket);
        $this->service->ticketsOrphaned(collect([$ticket]));
        $this->service->unassignedEscalation(collect([$ticket]));

        $fromClient = Message::create(['ticket_id' => $ticket->id, 'author_id' => $ticket->requester_id, 'body' => 'Mensaje del cliente', 'is_internal' => false]);
        $this->service->newReply($ticket, $fromClient);
        // Autor real (un usuario sin permisos de equipo, para no alterar los destinatarios): MySQL exige que exista.
        $fromTeam = Message::create(['ticket_id' => $ticket->id, 'author_id' => $ticket->assigned_to ?? $this->makeUser()->id, 'body' => 'Mensaje del equipo', 'is_internal' => false]);
        $this->service->newReply($ticket, $fromTeam);
    }

    /** @return array<int, TicketMail> */
    private function allQueued(): array
    {
        return Mail::queued(TicketMail::class)->all();
    }
}
