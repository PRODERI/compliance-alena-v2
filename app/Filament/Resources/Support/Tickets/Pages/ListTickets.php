<?php

namespace App\Filament\Resources\Support\Tickets\Pages;

use App\Enums\Support\TicketStatus;
use App\Filament\Resources\Support\SupportUi;
use App\Filament\Resources\Support\Tickets\TicketResource;
use App\Filament\Support\HasHelpText;
use App\Filament\Widgets\Support\SupportOverview;
use App\Policies\Support\TicketPolicy;
use App\Services\Support\TeamInboxCounts;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListTickets extends ListRecords
{
    use HasHelpText;

    protected static string $help = 'support_inbox';

    protected static string $resource = TicketResource::class;

    protected static ?string $title = 'Bandeja de soporte';

    protected function getHeaderWidgets(): array
    {
        return [SupportOverview::class];
    }

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        $user = SupportUi::actor();
        $counts = app(TeamInboxCounts::class)->for($user);

        return [
            'unassigned' => Tab::make('Sin asignar')->badge($counts['unassigned'])
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNull('assigned_to')->where('status', '!=', TicketStatus::Closed)),
            'mine' => Tab::make('Mis tickets activos')->badge($counts['mine'])
                ->modifyQueryUsing(fn (Builder $query) => $query->where('assigned_to', $user->getKey())->whereIn('status', TicketStatus::active())),
            'all' => Tab::make(TicketPolicy::isManager($user) ? 'Todos' : 'Sin asignar y míos'),
        ];
    }
}
