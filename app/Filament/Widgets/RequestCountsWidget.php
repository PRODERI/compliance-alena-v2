<?php

namespace App\Filament\Widgets;

use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Tarjetas del escritorio con las solicitudes que el usuario puede ver, por estado (v1: dashboard por rol). */
class RequestCountsWidget extends StatsOverviewWidget
{
    protected ?string $heading = 'Solicitudes';

    public static function canView(): bool
    {
        return self::actor()->hasAnyPermissionOf(Permission::ServiceRequests, Permission::OperatorService);
    }

    protected function getStats(): array
    {
        $counts = ServiceRequest::query()->visibleTo(self::actor())
            ->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $count = fn (ServiceRequestStatus ...$statuses) => (int) collect($statuses)->sum(fn (ServiceRequestStatus $s) => $counts[$s->value] ?? 0);

        return [
            Stat::make('Total', (int) $counts->sum()),
            Stat::make('Pendientes', $count(ServiceRequestStatus::Pending))->color('gray'),
            Stat::make('En proceso', $count(ServiceRequestStatus::InProcess))->color('info'),
            Stat::make('Intensificadas (DDI)', $count(ServiceRequestStatus::Intensified))->color('warning'),
            Stat::make('Realizadas', $count(ServiceRequestStatus::Done))->color('success'),
            Stat::make('Rechazadas', $count(ServiceRequestStatus::Rejected))->color('danger'),
            Stat::make('Canceladas', $count(ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient))->color('danger'),
        ];
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
