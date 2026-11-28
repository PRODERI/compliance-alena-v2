<?php

namespace App\Filament\Widgets;

use App\Enums\Catalog;
use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Tarjetas del escritorio con las solicitudes que el usuario puede ver (v1: dashboard por rol). Este bloque
 * muestra lo que está en curso ahora; RequestTotalsWidget, lo acumulado desde el inicio.
 */
class RequestCountsWidget extends StatsOverviewWidget
{
    protected int|array|null $columns = 4;

    public static function canView(): bool
    {
        return self::actor()->hasAnyPermissionOf(Permission::ServiceRequests, Permission::OperatorService);
    }

    protected function getHeading(): ?string
    {
        return __('ui.dashboard.current_heading');
    }

    protected function getStats(): array
    {
        return [
            Stat::make(__('ui.dashboard.open_total'), $this->count(ServiceRequestStatus::Pending, ServiceRequestStatus::InProcess, ServiceRequestStatus::Intensified))
                ->description(__('ui.dashboard.open_total_help')),
            Stat::make(__('ui.dashboard.pending'), $this->count(ServiceRequestStatus::Pending))->color('gray')
                ->description(__('ui.dashboard.pending_help')),
            Stat::make(__('ui.dashboard.in_process'), $this->count(ServiceRequestStatus::InProcess))->color('info')
                ->description(__('ui.dashboard.in_process_help')),
            Stat::make(__('ui.dashboard.ddi_current'), $this->count(ServiceRequestStatus::Intensified))->color('warning')
                ->description(__('ui.dashboard.ddi_current_help')),
        ];
    }

    protected function count(ServiceRequestStatus ...$statuses): int
    {
        $counts = $this->statusCounts();

        return (int) collect($statuses)->sum(fn (ServiceRequestStatus $s) => $counts[$s->value] ?? 0);
    }

    /** @return Collection<string, int> */
    protected function statusCounts(): Collection
    {
        return once(fn () => ServiceRequest::query()->visibleTo(self::actor())
            ->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'));
    }

    /**
     * DDI desde el inicio: las pedidas con un tipo de servicio intensificado (settings.enhanced en el catálogo)
     * y las que se intensificaron después.
     */
    protected function ddiTotal(): int
    {
        $enhanced = CatalogItem::active(Catalog::ServiceTypes)->filter(fn (CatalogItem $item) => $item->setting('enhanced') === true)->pluck('value')->all();

        return ServiceRequest::query()->visibleTo(self::actor())
            ->where(fn (Builder $q) => $q->whereIn('type_service', $enhanced)->orWhereNotNull('intensified_at'))
            ->count();
    }

    protected static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
