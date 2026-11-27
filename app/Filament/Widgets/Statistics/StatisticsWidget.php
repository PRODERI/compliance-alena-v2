<?php

namespace App\Filament\Widgets\Statistics;

use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\ServiceRequests\RequestStatistics;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Illuminate\Support\Collection;

/** Base de los gráficos de la página Estadísticas: filas filtradas con el alcance del usuario. */
abstract class StatisticsWidget extends ChartWidget
{
    use InteractsWithPageFilters;

    /** Paleta neutra para series sin color propio. */
    protected const PALETTE = ['#2563eb', '#f59e0b', '#16a34a', '#dc2626', '#7c3aed', '#0891b2', '#db2777', '#65a30d', '#94a3b8'];

    protected ?string $maxHeight = '280px';

    /** @return Collection<int, ServiceRequest> */
    protected function rows(): Collection
    {
        /** @var User $user */
        $user = auth()->user();

        return app(RequestStatistics::class)->rows($user, (array) $this->pageFilters);
    }

    protected function stats(): RequestStatistics
    {
        return app(RequestStatistics::class);
    }

    /**
     * @param  array<string, int>  $series
     * @return array<string, mixed>
     */
    protected function dataset(array $series, string $label, bool $multicolor = false): array
    {
        return [
            'datasets' => [[
                'label' => $label,
                'data' => array_values($series),
                'backgroundColor' => $multicolor
                    ? array_slice(array_merge(self::PALETTE, self::PALETTE, self::PALETTE), 0, max(count($series), 1))
                    : self::PALETTE[0],
            ]],
            'labels' => array_keys($series),
        ];
    }
}
