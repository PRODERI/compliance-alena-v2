<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\QuickActionsWidget;
use App\Filament\Widgets\RequestCountsWidget;
use App\Filament\Widgets\RequestTotalsWidget;
use App\Filament\Widgets\SemaforoWidget;
use App\Models\User;
use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

/** Escritorio: "¿Qué quieres hacer hoy?", el semáforo del mes y las solicitudes por estado. */
class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Escritorio';

    public function getHeading(): string|Htmlable
    {
        /** @var User $user */
        $user = auth()->user();

        $first = Str::of((string) $user->name)->trim()->before(' ')->lower()->title();

        return __('ui.dashboard.greeting', ['name' => $first]);
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('ui.dashboard.subheading');
    }

    public function getWidgets(): array
    {
        return [
            QuickActionsWidget::class,
            SemaforoWidget::class,
            RequestCountsWidget::class,
            RequestTotalsWidget::class,
        ];
    }

    public function getColumns(): int|array
    {
        return 1;
    }
}
