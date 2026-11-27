<?php

namespace App\Filament\Widgets\Statistics;

class PersonTypeChart extends StatisticsWidget
{
    protected ?string $heading = 'Distribución por tipo de persona';

    protected function getType(): string
    {
        return 'pie';
    }

    protected function getData(): array
    {
        return $this->dataset($this->stats()->countBy($this->rows(), 'person_type'), 'Solicitudes', multicolor: true);
    }
}
