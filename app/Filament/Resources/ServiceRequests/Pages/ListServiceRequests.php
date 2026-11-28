<?php

namespace App\Filament\Resources\ServiceRequests\Pages;

use App\Enums\ServiceRequestStatus;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Support\CreatesFromTable;
use App\Filament\Support\HasHelpText;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/** Mis solicitudes con contadores por estado (v1: tarjetas y lista de Mis solicitudes). */
class ListServiceRequests extends ListRecords
{
    use CreatesFromTable;
    use HasHelpText;

    protected static string $help = 'service_requests';

    protected static string $resource = ServiceRequestResource::class;

    protected function tableCreateActions(): array
    {
        return [
            CreateAction::make()->label('Nueva solicitud'),
        ];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $counts = ServiceRequestResource::getEloquentQuery()
            ->toBase()->reorder()->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status');

        $tab = fn (string $label, ServiceRequestStatus ...$statuses) => Tab::make($label)
            ->badge((int) collect($statuses)->sum(fn (ServiceRequestStatus $status) => $counts[$status->value] ?? 0))
            ->badgeColor($statuses[0]->getColor())
            ->extraAttributes(['class' => 'alena-tab-'.$statuses[0]->getColor()])
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses));

        return [
            'all' => Tab::make('Todas')->badge((int) $counts->sum()),
            'pending' => $tab('Pendientes', ServiceRequestStatus::Pending),
            'in_process' => $tab('En proceso', ServiceRequestStatus::InProcess),
            'intensified' => $tab('Intensificadas', ServiceRequestStatus::Intensified),
            'done' => $tab('Realizadas', ServiceRequestStatus::Done),
            'rejected' => $tab('Rechazadas', ServiceRequestStatus::Rejected),
            'cancelled' => $tab('Canceladas', ServiceRequestStatus::Cancelled, ServiceRequestStatus::CancelledByClient),
        ];
    }
}
