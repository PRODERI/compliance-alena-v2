<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\RequestCountsWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\AccountWidget;

/** Escritorio: cuenta del usuario y sus solicitudes por estado. */
class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Escritorio';

    public function getWidgets(): array
    {
        return [
            AccountWidget::class,
            RequestCountsWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
