<?php

namespace App\Filament\Widgets\Statistics;

use App\Models\User;
use App\Services\ServiceRequests\RequestStatistics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Indicadores de la página Estadísticas (v1: tarjetas KPI de las estadísticas DD y General). */
class KpisWidget extends StatsOverviewWidget
{
    use InteractsWithPageFilters;

    protected function getStats(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $stats = app(RequestStatistics::class);
        $kpis = $stats->kpis($stats->rows($user, (array) $this->pageFilters));
        $number = fn (float|int $value) => number_format($value, is_float($value) ? 1 : 0, ',', '.');

        return [
            Stat::make('Solicitudes', $number($kpis['total'])),
            Stat::make('Activas', $number($kpis['active']))->description('Pendientes, en proceso o intensificadas'),
            Stat::make('Realizadas', $number($kpis['done']))->description($number($kpis['done_pct']).' % del total')->color('success'),
            Stat::make('Favorables', $number($kpis['favorable_pct']).' %')->description('De las realizadas'),
            Stat::make('PEP', $number($kpis['pep_pct']).' %')->description('De las realizadas')->color('danger'),
            Stat::make('Días promedio', $number($kpis['average_days']))->description('De la solicitud al cierre'),
            Stat::make('Canceladas o rechazadas', $number($kpis['closed_negative']))->color('gray'),
        ];
    }
}
