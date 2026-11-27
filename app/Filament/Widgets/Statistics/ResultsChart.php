<?php

namespace App\Filament\Widgets\Statistics;

use App\Enums\ServiceRequestStatus;

class ResultsChart extends StatisticsWidget
{
    protected ?string $heading = 'Distribución por concepto';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        return $this->dataset($this->stats()->countBy($this->rows()->where('status', ServiceRequestStatus::Done), 'result'), 'Realizadas', multicolor: true);
    }
}
