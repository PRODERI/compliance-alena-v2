<?php

namespace App\Filament\Resources\Support\MyTickets\Pages;

use App\Enums\Support\TicketStatus;
use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Filament\Resources\Support\SupportUi;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListMyTickets extends ListRecords
{
    protected static string $resource = MyTicketResource::class;

    protected static ?string $title = 'Mis tickets';

    protected function getHeaderActions(): array
    {
        return [SupportUi::createTicketAction()];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return [
            'open' => Tab::make('En curso')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', MyTicketResource::openStatuses())),
            'closed' => Tab::make('Cerrados')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', TicketStatus::Closed)),
            'all' => Tab::make('Todos'),
        ];
    }
}
