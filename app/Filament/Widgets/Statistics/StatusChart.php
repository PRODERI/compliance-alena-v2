<?php

namespace App\Filament\Widgets\Statistics;

class StatusChart extends StatisticsWidget
{
    protected ?string $heading = 'Distribución por estado';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        return $this->dataset($this->stats()->countBy($this->rows(), 'status'), 'Solicitudes', multicolor: true);
    }
}
