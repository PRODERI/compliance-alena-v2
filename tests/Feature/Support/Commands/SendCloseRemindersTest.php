<?php

namespace Tests\Feature\Support\Commands;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Event;
use App\Models\Support\Setting;
use App\Models\Support\Ticket;
use App\Services\Support\TicketNotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\Feature\Support\Services\ServiceTestCase;

class SendCloseRemindersTest extends ServiceTestCase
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

    /** @param  array<mixed>  $extra */
    private function resolved(\DateTimeInterface $closesAt, array $extra = []): Ticket
    {
        return $this->makeTicket($this->makeUser(), array_merge([
            'status' => TicketStatus::Resolved,
            'resolved_at' => $this->now,
            'closes_at' => $closesAt,
        ], $extra));
    }

    private function run_(): string
    {
        $this->assertSame(0, Artisan::call('support:send-close-reminders'));

        return trim(Artisan::output());
    }

    public function test_envia_solo_a_los_que_cumplen_y_registra_evento(): void
    {
        $inside = $this->resolved($this->now->copy()->addHours(10));
        $alreadySent = $this->resolved($this->now->copy()->addHours(10), ['close_reminder_sent_at' => $this->now->copy()->subHour()]);
        $far = $this->resolved($this->now->copy()->addHours(30));
        $expired = $this->resolved($this->now->copy()->subMinute());
        $open = $this->makeTicket($this->makeUser(), ['closes_at' => $this->now->copy()->addHours(5)]);
        $closed = $this->makeTicket($this->makeUser(), ['status' => TicketStatus::Closed, 'closes_at' => $this->now->copy()->addHours(5)]);

        $notified = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$notified) {
            $m->shouldReceive('closeReminder')->once()->andReturnUsing(function (Ticket $t) use (&$notified) {
                $notified[] = $t->id;
            });
        });

        $this->assertSame('Recordatorios enviados: 1', $this->run_());

        $this->assertSame([$inside->id], $notified);
        $this->assertEquals($this->now, $inside->fresh()->close_reminder_sent_at);
        $this->assertNull($far->fresh()->close_reminder_sent_at);
        $this->assertNull($expired->fresh()->close_reminder_sent_at);
        $this->assertNull($open->fresh()->close_reminder_sent_at);
        $this->assertNull($closed->fresh()->close_reminder_sent_at);
        $this->assertEquals($this->now->copy()->subHour(), $alreadySent->fresh()->close_reminder_sent_at);

        $events = Event::where('type', 'reminder_sent')->get();
        $this->assertCount(1, $events);
        $this->assertSame($inside->id, $events[0]->ticket_id);
        $this->assertNull($events[0]->actor_id);
    }

    public function test_es_idempotente(): void
    {
        $this->resolved($this->now->copy()->addHours(3));
        $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldReceive('closeReminder')->once());

        $this->assertSame('Recordatorios enviados: 1', $this->run_());
        $this->assertSame('Recordatorios enviados: 0', $this->run_());
        $this->assertSame(1, Event::where('type', 'reminder_sent')->count());
    }

    public function test_limites_exactos(): void
    {
        $atLimit = $this->resolved($this->now->copy()->addHours(24));
        $afterLimit = $this->resolved($this->now->copy()->addHours(24)->addSecond());
        $beforeLimit = $this->resolved($this->now->copy()->addHours(24)->subSecond());
        $atNow = $this->resolved($this->now->copy());
        $afterNow = $this->resolved($this->now->copy()->addSecond());

        $notified = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$notified) {
            $m->shouldReceive('closeReminder')->andReturnUsing(function (Ticket $t) use (&$notified) {
                $notified[] = $t->id;
            });
        });

        $this->assertSame('Recordatorios enviados: 3', $this->run_());
        $this->assertEqualsCanonicalizing([$atLimit->id, $beforeLimit->id, $afterNow->id], $notified);
        $this->assertNull($afterLimit->fresh()->close_reminder_sent_at);
        $this->assertNull($atNow->fresh()->close_reminder_sent_at);
    }

    public function test_respeta_el_umbral_configurado(): void
    {
        $t = $this->resolved($this->now->copy()->addHours(30));
        $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldReceive('closeReminder')->once());

        Setting::set('close_reminder_hours', 48);

        $this->assertSame('Recordatorios enviados: 1', $this->run_());
        $this->assertNotNull($t->fresh()->close_reminder_sent_at);
    }

    public function test_sin_candidatos_no_notifica(): void
    {
        $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldNotReceive('closeReminder'));

        $this->assertSame('Recordatorios enviados: 0', $this->run_());
    }

    public function test_carrera_ticket_reabierto_entre_lectura_y_update_no_se_reclama(): void
    {
        $raced = $this->resolved($this->now->copy()->addHours(2));
        $normal = $this->resolved($this->now->copy()->addHours(3));

        /** @var bool $armed */
        $armed = true;
        Ticket::retrieved(function (Ticket $t) use (&$armed, $raced) {
            if ($armed && $t->id === $raced->id) {
                DB::table('support_tickets')->where('id', $raced->id)->update(['status' => 'open']);
            }
        });

        $notified = [];
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$notified) {
            $m->shouldReceive('closeReminder')->andReturnUsing(function (Ticket $t) use (&$notified) {
                $notified[] = $t->id;
            });
        });

        try {
            $this->assertSame('Recordatorios enviados: 1', $this->run_());
        } finally {
            $armed = false;
        }

        $this->assertSame([$normal->id], $notified);
        $this->assertNull($raced->fresh()->close_reminder_sent_at);
        $this->assertSame(0, Event::where('ticket_id', $raced->id)->where('type', 'reminder_sent')->count());
    }

    public function test_fallo_de_notificacion_no_frena_a_los_demas(): void
    {
        $a = $this->resolved($this->now->copy()->addHours(2));
        $b = $this->resolved($this->now->copy()->addHours(3));

        $calls = 0;
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$calls) {
            $m->shouldReceive('closeReminder')->twice()->andReturnUsing(function () use (&$calls) {
                if (++$calls === 1) {
                    throw new \RuntimeException('SMTP caído');
                }
            });
        });

        $this->assertSame('Recordatorios enviados: 2', $this->run_());
        $this->assertSame(2, $calls);
        $this->assertNotNull($a->fresh()->close_reminder_sent_at);
        $this->assertNotNull($b->fresh()->close_reminder_sent_at);
    }
}
