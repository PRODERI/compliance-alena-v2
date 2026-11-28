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
            Stat::make(__('ui.dashboard.total'), (int) $this->statusCounts()->sum())
                ->description(__('ui.dashboard.total_help')),
            Stat::make(__('ui.dashboard.done'), $this->count(ServiceRequestStatus::Done))->color('success')
                ->description(__('ui.dashboard.done_help')),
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
