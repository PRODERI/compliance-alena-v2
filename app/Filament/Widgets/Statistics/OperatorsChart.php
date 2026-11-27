<?php

namespace App\Filament\Widgets\Statistics;

class OperatorsChart extends StatisticsWidget
{
    protected ?string $heading = 'Realizadas por operador';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        return $this->dataset($this->stats()->doneByOperator($this->rows()), 'Realizadas', multicolor: false);
    }
}
