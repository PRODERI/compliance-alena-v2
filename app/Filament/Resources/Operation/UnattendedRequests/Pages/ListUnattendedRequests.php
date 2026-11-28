<?php

namespace App\Filament\Resources\Operation\UnattendedRequests\Pages;

use App\Enums\ServiceRequestStatus as Status;
use App\Filament\Resources\Operation\Support\HasStatusTabs;
use App\Filament\Resources\Operation\UnattendedRequests\UnattendedRequestResource;
use App\Filament\Support\HasHelpText;
use Filament\Resources\Pages\ListRecords;

class ListUnattendedRequests extends ListRecords
{
    use HasHelpText;
    use HasStatusTabs;

    protected static string $help = 'unattended';

    protected static string $resource = UnattendedRequestResource::class;

    protected static ?string $title = 'Sin asignar';

    /** Pendientes (por tomar) separadas de las rechazadas y las canceladas que nadie tomó. */
    public function getTabs(): array
    {
        return $this->statusTabs(UnattendedRequestResource::getEloquentQuery(), [
            'pending' => [__('ui.unattended_tabs.pending'), [Status::Pending]],
            'rejected' => [__('ui.unattended_tabs.rejected'), [Status::Rejected]],
            'cancelled' => [__('ui.unattended_tabs.cancelled'), [Status::Cancelled, Status::CancelledByClient]],
        ]);
    }
}
