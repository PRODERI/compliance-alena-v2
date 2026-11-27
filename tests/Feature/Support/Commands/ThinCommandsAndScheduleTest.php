<?php

namespace Tests\Feature\Support\Commands;

use App\Services\Support\TicketAssignmentService;
use App\Services\Support\TicketWorkflowService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Mockery\MockInterface;
use Tests\Feature\Support\Services\ServiceTestCase;

class ThinCommandsAndScheduleTest extends ServiceTestCase
{
    public function test_close_expired_delega_en_el_servicio(): void
    {
        $this->mock(TicketWorkflowService::class, fn (MockInterface $m) => $m->shouldReceive('closeExpired')->once()->andReturn(3));

        $this->assertSame(0, Artisan::call('support:close-expired'));
        $this->assertSame('Tickets cerrados por tiempo: 3', trim(Artisan::output()));
    }

    public function test_release_orphans_delega_en_el_servicio(): void
    {
        $this->mock(TicketAssignmentService::class, fn (MockInterface $m) => $m->shouldReceive('releaseOrphans')->once()->andReturn(0));

        $this->assertSame(0, Artisan::call('support:release-orphans'));
        $this->assertSame('Tickets liberados: 0', trim(Artisan::output()));
    }

    public function test_programacion_de_los_cinco_comandos_y_backups_intactos(): void
    {
        $events = collect(app(Schedule::class)->events());
        $support = $events->filter(fn ($e) => str_contains($e->command, 'support:'));

        $this->assertCount(5, $support);

        $expected = [
            'support:close-expired' => '*/10 * * * *',
            'support:send-close-reminders' => '0 * * * *',
            'support:escalate-unassigned' => '*/30 * * * *',
            'support:unassigned-digest' => '0 * * * *',
            'support:release-orphans' => '0 0 * * *',
        ];

        foreach ($expected as $command => $cron) {
            $event = $support->first(fn ($e) => str_ends_with(trim($e->command), $command));
            $this->assertNotNull($event, $command);
            $this->assertSame($cron, $event->expression, $command);
            $this->assertTrue($event->withoutOverlapping, $command);
            $this->assertTrue($event->onOneServer, $command);
        }

        $this->assertCount(1, $events->filter(fn ($e) => str_contains($e->command, 'backup:run')));
        $this->assertCount(1, $events->filter(fn ($e) => str_contains($e->command, 'backup:clean')));
    }
}
