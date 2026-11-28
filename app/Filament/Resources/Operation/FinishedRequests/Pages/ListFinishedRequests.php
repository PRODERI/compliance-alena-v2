<?php

namespace App\Filament\Resources\Operation\FinishedRequests\Pages;

use App\Enums\ServiceRequestStatus as Status;
use App\Filament\Resources\Operation\FinishedRequests\FinishedRequestResource;
use App\Filament\Resources\Operation\Support\HasStatusTabs;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;

class ListFinishedRequests extends ListRecords
{
    use HasHelpText;
    use HasStatusTabs;

    protected static string $help = 'finished';

    protected static string $resource = FinishedRequestResource::class;

    protected static ?string $title = 'Finalizadas';

    /** Las realizadas separadas de las canceladas, cada una con su conteo. */
    public function getTabs(): array
    {
        return $this->statusTabs(FinishedRequestResource::getEloquentQuery(), [
            'done' => [__('ui.unattended_tabs.done'), [Status::Done]],
            'cancelled' => [__('ui.unattended_tabs.cancelled'), [Status::Cancelled, Status::CancelledByClient]],
        ]);
    }
}
