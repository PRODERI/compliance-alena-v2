<?php

namespace App\Filament\Widgets\Support;

use App\Filament\Resources\Support\SupportUi;
use App\Filament\Resources\Support\Tickets\TicketResource;
use App\Services\Support\TeamInboxCounts;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Tarjetas de la bandeja del equipo (v1: Support/Admin/Dashboard y DashboardSummary). Cuentan lo que el agente ve. */
class SupportOverview extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '60s';

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $inbox = app(TeamInboxCounts::class)->for(SupportUi::actor());
        $count = fn (string $quick) => TicketResource::applyQuick(TicketResource::ticketQuery(), $quick)->count();
        $quick = fn (string $quick) => TicketResource::getUrl('index', ['tab' => 'all', 'filters' => ['quick' => ['value' => $quick]]]);

        return [
            Stat::make('Sin asignar', $inbox['unassigned'])->color('warning')
                ->url(TicketResource::getUrl('index', ['tab' => 'unassigned'])),
            Stat::make('Mis tickets activos', $inbox['mine'])
                ->url(TicketResource::getUrl('index', ['tab' => 'mine'])),
            Stat::make(TicketResource::QUICK['sla_overdue'], $count('sla_overdue'))->color('danger')->url($quick('sla_overdue')),
            Stat::make(TicketResource::QUICK['sla_soon'], $count('sla_soon'))->color('warning')->url($quick('sla_soon'))
                ->description('Vencen en menos de '.config('support.soon_hours').' h'),
            Stat::make(TicketResource::QUICK['waiting'], $count('waiting'))->url($quick('waiting')),
            Stat::make(TicketResource::QUICK['closing'], $count('closing'))->url($quick('closing'))
                ->description('Resueltos que se cierran en menos de '.config('support.closing_hours').' h'),
        ];
    }
}
