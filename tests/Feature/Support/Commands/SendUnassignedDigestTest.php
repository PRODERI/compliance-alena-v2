<?php

namespace Tests\Feature\Support\Commands;

use App\Enums\Support\TicketStatus;
use App\Models\Support\Event;
use App\Models\Support\Ticket;
use App\Services\Support\TicketNotificationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Mockery\MockInterface;
use Tests\Feature\Support\Services\ServiceTestCase;

class SendUnassignedDigestTest extends ServiceTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  array<mixed>  $state */
    private function ticket(int $hoursOld, array $state = []): Ticket
    {
        return $this->makeTicket($this->makeUser(), array_merge([
            'created_at' => now()->subHours($hoursOld),
        ], $state));
    }

    public function test_envia_los_sin_asignar_mas_antiguos_primero_y_no_marca_nada(): void
    {
        Carbon::setTestNow('2026-11-06 12:00:00');
        $agent = $this->makeAgent();
        $newest = $this->ticket(1);
        $oldest = $this->ticket(9, ['status' => TicketStatus::WaitingCustomer]);
        $middle = $this->ticket(5);
        $this->ticket(7, ['status' => TicketStatus::Assigned, 'assigned_to' => $agent->id]);
        $this->ticket(7, ['status' => TicketStatus::Resolved]);
        $this->ticket(7, ['status' => TicketStatus::Closed]);

        $received = null;
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$received) {
            $m->shouldReceive('unassignedDigest')->once()->andReturnUsing(function (Collection $c) use (&$received) {
                $received = $c;
            });
        });

        $this->assertSame(0, Artisan::call('support:unassigned-digest'));
        $this->assertSame('Tickets sin asignar en el resumen: 3', trim(Artisan::output()));

        $this->assertSame([$oldest->id, $middle->id, $newest->id], $received->pluck('id')->all());
        $this->assertSame(0, Ticket::whereNotNull('unassigned_alert_sent_at')->orWhereNotNull('escalated_at')->count());
        $this->assertSame(0, Event::count());
    }

    public function test_limita_a_50(): void
    {
        for ($i = 0; $i < 52; $i++) {
            $this->ticket(100 - $i);
        }

        $count = null;
        $this->mock(TicketNotificationService::class, function (MockInterface $m) use (&$count) {
            $m->shouldReceive('unassignedDigest')->once()->andReturnUsing(function (Collection $c) use (&$count) {
                $count = $c->count();
            });
        });

        Artisan::call('support:unassigned-digest');

        $this->assertSame(50, $count);
        $this->assertSame('Tickets sin asignar en el resumen: 50', trim(Artisan::output()));
    }

    public function test_sin_tickets_no_llama_al_servicio(): void
    {
        $this->ticket(3, ['status' => TicketStatus::Closed]);
        $this->mock(TicketNotificationService::class, fn (MockInterface $m) => $m->shouldNotReceive('unassignedDigest'));

        $this->assertSame(0, Artisan::call('support:unassigned-digest'));
        $this->assertSame('Tickets sin asignar en el resumen: 0', trim(Artisan::output()));
    }
}
