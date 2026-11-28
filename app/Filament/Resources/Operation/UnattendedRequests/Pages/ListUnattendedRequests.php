<?php

namespace App\Filament\Resources\Operation\UnattendedRequests\Pages;

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\Operation\UnattendedRequests\UnattendedRequestResource;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListUnattendedRequests extends ListRecords
{
    use HasHelpText;

    protected static string $help = 'unattended';

    protected static string $resource = UnattendedRequestResource::class;

    protected static ?string $title = 'Sin asignar';

    /** Pendientes (por tomar) separadas de las rechazadas sin operador, cada una con su conteo. */
    public function getTabs(): array
    {
        $counts = UnattendedRequestResource::getEloquentQuery()
            ->toBase()->reorder()->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status');

        $tab = fn (string $label, ServiceRequestStatus $status) => Tab::make($label)
            ->badge((int) ($counts[$status->value] ?? 0))
            ->badgeColor($status->getColor())
            ->extraAttributes(['class' => 'alena-tab-'.$status->getColor()])
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));

        return [
            'pending' => $tab(__('ui.unattended_tabs.pending'), ServiceRequestStatus::Pending),
            'rejected' => $tab(__('ui.unattended_tabs.rejected'), ServiceRequestStatus::Rejected),
        ];
    }
}
