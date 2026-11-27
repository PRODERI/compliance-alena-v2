<?php

namespace App\Filament\Widgets\Statistics;

use App\Enums\Catalog;
use App\Models\CatalogItem;
use App\Models\User;
use App\Services\ServiceRequests\RequestStatistics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\Widget;

/** Resumen por cliente (v1: tabla de las estadísticas), con una columna por resultado del catálogo. */
class ClientsTableWidget extends Widget
{
    use InteractsWithPageFilters;

    protected string $view = 'filament.widgets.clients-table';

    protected int|string|array $columnSpan = 'full';

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        /** @var User $user */
        $user = auth()->user();
        $stats = app(RequestStatistics::class);

        return [
            'rows' => $stats->byClient($stats->rows($user, (array) $this->pageFilters)),
            'results' => CatalogItem::options(Catalog::Results),
        ];
    }
}
