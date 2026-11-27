<?php

namespace Tests\Feature\Support\Commands;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Event;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Services\Support\TicketNotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\Feature\Support\Services\ServiceTestCase;

class EscalateUnassignedTicketsTest extends ServiceTestCase
{
    private Carbon $now;

    protected function setUp(): void
    {
        parent::setUp();

        $this->now = Carbon::parse('2026-11-06 12:00:00');
        Carbon::setTestNow($this->now);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  array<mixed>  $state */
    private function ticket(int $hoursOld, array $state = []): Ticket
    {
        return $this->makeTicket($this->makeUser(), array_merge([
            'created_at' => $this->now->copy()->subHours($hoursOld),
        ], $state));
    }

    private function run_(): string
    {
        $this->assertSame(0, Artisan::call('support:escalate-unassigned'));

        return trim(Artisan::output());
    }

    public function test_escala_solo_los_que_cumplen_con_una_sola_notificacion(): void
    {
        $agent = $this->makeAgent();
        $open = $this->ticket(5);
        $waiting = $this->ticket(6, ['status' => TicketStatus::WaitingCustomer]);
        $young = $this->ticket(1);
        $assigned = $this->ticket(10, ['status' => TicketStatus::Assigned, 'assigned_to' => $agent->id]);
        $escalated = $this->ticket(10, ['escalated_at' => $this->now->copy()->subHour()]);
        $resolved = $this->ticket(10, ['status' => TicketStatus::Resolved]);
        $closed = $this->ticket(10, ['status' => TicketStatus::Closed]);

        $received = null;
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$received) {
            $m->shouldReceive('unassignedEscalation')->once()->andReturnUsing(function (Collection $c) use (&$received) {
                $received = $c;
            });
        });

        $this->assertSame('Tickets escalados: 2', $this->run_());

        $this->assertEqualsCanonicalizing([$open->id, $waiting->id], $received->pluck('id')->all());
        foreach ([$open, $waiting] as $t) {
            $fresh = $t->fresh();
            $this->assertEquals($this->now, $fresh->escalated_at);
            $this->assertEquals($this->now, $fresh->unassigned_alert_sent_at);
        }
        foreach ([$young, $assigned, $resolved, $closed] as $t) {
            $this->assertNull($t->fresh()->escalated_at);
            $this->assertNull($t->fresh()->unassigned_alert_sent_at);
        }
        $this->assertEquals($this->now->copy()->subHour(), $escalated->fresh()->escalated_at);

        $events = Event::where('type', 'escalated')->get();
        $this->assertCount(2, $events);
        $this->assertEqualsCanonicalizing([$open->id, $waiting->id], $events->pluck('ticket_id')->all());
        $this->assertTrue($events->every(fn ($e) => $e->actor_id === null));
    }

    public function test_es_idempotente_y_no_notifica_si_no_hay_nada(): void
    {
        $this->ticket(5);
        $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldReceive('unassignedEscalation')->once());

        $this->assertSame('Tickets escalados: 1', $this->run_());
        $this->assertSame('Tickets escalados: 0', $this->run_());
        $this->assertSame(1, Event::where('type', 'escalated')->count());
    }

    public function test_sin_candidatos_no_llama_al_servicio(): void
    {
        $this->ticket(1);
        $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldNotReceive('unassignedEscalation'));

        $this->assertSame('Tickets escalados: 0', $this->run_());
    }

    public function test_limite_exacto_de_horas(): void
    {
        $exact = $this->makeTicket($this->makeUser(), ['created_at' => $this->now->copy()->subHours(4)]);
        $before = $this->makeTicket($this->makeUser(), ['created_at' => $this->now->copy()->subHours(4)->addSecond()]);
        $after = $this->makeTicket($this->makeUser(), ['created_at' => $this->now->copy()->subHours(4)->subSecond()]);

        $received = null;
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$received) {
            $m->shouldReceive('unassignedEscalation')->once()->andReturnUsing(function (Collection $c) use (&$received) {
                $received = $c;
            });
        });

        $this->assertSame('Tickets escalados: 2', $this->run_());
        $this->assertEqualsCanonicalizing([$exact->id, $after->id], $received->pluck('id')->all());
        $this->assertNull($before->fresh()->escalated_at);
    }

    public function test_respeta_el_umbral_configurado(): void
    {
        $t = $this->ticket(2);
        $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldReceive('unassignedEscalation')->once());

        Setting::set('unassigned_escalation_hours', 2);

        $this->assertSame('Tickets escalados: 1', $this->run_());
        $this->assertNotNull($t->fresh()->escalated_at);
    }

    public function test_carrera_ticket_asignado_entre_lectura_y_update_no_se_reclama(): void
    {
        $agent = $this->makeAgent();
        $raced = $this->ticket(6);
        $normal = $this->ticket(7);

        /** @var bool $armed */
        $armed = true;
        Ticket::retrieved(function (Ticket $t) use (&$armed, $raced, $agent) {
            if ($armed && $t->id === $raced->id) {
                DB::table('support_tickets')->where('id', $raced->id)->update(['assigned_to' => $agent->id]);
            }
        });

        $received = null;
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$received) {
            $m->shouldReceive('unassignedEscalation')->once()->andReturnUsing(function (Collection $c) use (&$received) {
                $received = $c;
            });
        });

        try {
            $this->assertSame('Tickets escalados: 1', $this->run_());
        } finally {
            $armed = false;
        }

        $this->assertSame([$normal->id], $received->pluck('id')->all());
        $this->assertNull($raced->fresh()->escalated_at);
        $this->assertSame(0, Event::where('ticket_id', $raced->id)->where('type', 'escalated')->count());
    }

    public function test_fallo_de_notificacion_no_cambia_el_resultado(): void
    {
        $t = $this->ticket(5);
        $this->mock(TicketNotificationService::class, function (MockInterface $m) {
            $m->shouldReceive('unassignedEscalation')->once()->andThrow(new \RuntimeException('SMTP caído'));
        });

        $this->assertSame('Tickets escalados: 1', $this->run_());
        $this->assertNotNull($t->fresh()->escalated_at);
    }
}
