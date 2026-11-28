<?php

namespace App\Filament\Resources\Operation\Support;

use App\Enums\ServiceRequestStatus;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Pestañas por estado de una bandeja, con su conteo y el color del semáforo del estado. */
trait HasStatusTabs
{
    /**
     * @param  Builder<covariant Model>  $query  la bandeja completa
     * @param  array<string, array{0: string, 1: list<ServiceRequestStatus>}>  $definitions  clave => [etiqueta, estados]
     * @return array<string, Tab>
     */
    protected function statusTabs(Builder $query, array $definitions): array
    {
        $counts = $query->toBase()->reorder()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect($definitions)->map(function (array $definition) use ($counts) {
            [$label, $statuses] = $definition;
            $color = $statuses[0]->getColor();

            return Tab::make($label)
                ->badge((int) collect($statuses)->sum(fn (ServiceRequestStatus $status) => $counts[$status->value] ?? 0))
                ->badgeColor($color)
                ->extraAttributes(['class' => 'alena-tab-'.$color])
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses));
        })->all();
    }
}
