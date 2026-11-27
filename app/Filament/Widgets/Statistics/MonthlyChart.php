<?php

namespace App\Filament\Widgets\Statistics;

class MonthlyChart extends StatisticsWidget
{
    protected ?string $heading = 'Tendencia mensual de solicitudes';

    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->dataset($this->stats()->byMonth($this->rows()), 'Solicitudes', multicolor: false);
    }
}
