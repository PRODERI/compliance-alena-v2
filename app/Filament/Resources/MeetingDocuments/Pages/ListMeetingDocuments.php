<?php

namespace App\Filament\Resources\MeetingDocuments\Pages;

use App\Filament\Resources\MeetingDocuments\MeetingDocumentResource;
use App\Filament\Support\HasHelpText;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMeetingDocuments extends ListRecords
{
    use HasHelpText;

    protected static string $help = 'meetings';

    protected static string $resource = MeetingDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
