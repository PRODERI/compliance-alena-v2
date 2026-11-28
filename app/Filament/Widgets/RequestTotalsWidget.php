<?php

namespace App\Filament\Widgets;

use App\Enums\ServiceRequestStatus;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Solicitudes acumuladas desde el inicio, separadas de las que están en curso (RequestCountsWidget). */
class RequestTotalsWidget extends RequestCountsWidget
{
    protected int|array|null $columns = 4;

    protected function getHeading(): ?string
    {
        return __('ui.dashboard.totals_heading');
    }

    protected function getStats(): array
    {
        return [
            Stat::make('Total', (int) $this->statusCounts()->sum()),
            Stat::make('Realizadas', $this->count(ServiceRequestStatus::Done))->color('success'),
            Stat::make(__('ui.dashboard.closed_unfinished'), $this->count(ServiceRequestStatus::Rejected, ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient))
                ->color('danger')
                ->description(__('ui.dashboard.closed_unfinished_help', [
                    'rejected' => $this->count(ServiceRequestStatus::Rejected),
                    'cancelled' => $this->count(ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient),
                ])),
            Stat::make(__('ui.dashboard.ddi_total'), $this->ddiTotal())->color('warning')
                ->description(__('ui.dashboard.ddi_total_help')),
        ];
    }
}
