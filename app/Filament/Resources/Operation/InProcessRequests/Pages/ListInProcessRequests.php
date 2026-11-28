<?php

namespace App\Filament\Resources\Operation\InProcessRequests\Pages;

use App\Enums\ServiceRequestStatus as Status;
use App\Filament\Resources\Operation\InProcessRequests\InProcessRequestResource;
use App\Filament\Resources\Operation\Support\HasStatusTabs;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;

class ListInProcessRequests extends ListRecords
{
    use HasHelpText;
    use HasStatusTabs;

    protected static string $help = 'in_process';

    protected static string $resource = InProcessRequestResource::class;

    protected static ?string $title = 'En proceso';

    /** Las que está trabajando, las intensificadas y las que rechazó y esperan la corrección del cliente. */
    public function getTabs(): array
    {
        return $this->statusTabs(InProcessRequestResource::getEloquentQuery(), [
            'in_process' => [__('ui.unattended_tabs.in_process'), [Status::InProcess]],
            'intensified' => [__('ui.unattended_tabs.intensified'), [Status::Intensified]],
            'rejected' => [__('ui.unattended_tabs.rejected_waiting'), [Status::Rejected]],
        ]);
    }
}
