<?php

namespace App\Filament\Widgets\Statistics;

class ServiceTypeChart extends StatisticsWidget
{
    protected ?string $heading = 'Distribución por tipo de servicio';

    protected function getType(): string
    {
        return 'pie';
    }

    protected function getData(): array
    {
        return $this->dataset($this->stats()->countBy($this->rows(), 'type_service'), 'Solicitudes', multicolor: true);
    }
}
