<?php

namespace App\Filament\Resources\Support\MyTickets\Pages;

use App\Enums\Support\TicketStatus;
use App\Filament\Resources\Support\Concerns\CollectsCaptures;
use App\Filament\Resources\Support\MyTickets\MyTicketResource;
use App\Filament\Resources\Support\SupportUi;
use App\Filament\Support\CreatesFromTable;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListMyTickets extends ListRecords
{
    use CollectsCaptures;
    use CreatesFromTable;
    use HasHelpText;

    protected static string $help = 'my_tickets';

    protected static string $resource = MyTicketResource::class;

    protected static ?string $title = 'Mis tickets';

    /** Viniendo del asistente ("¿No se resolvió?"), abre el formulario del ticket con la pregunta ya escrita. */
    public function mount(): void
    {
        parent::mount();

        if (request()->boolean('asistente')) {
            $this->defaultTableAction = 'create';
        }
    }

    protected function tableCreateActions(): array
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
