<?php

namespace App\Filament\Resources\MeetingDocuments\Pages;

use App\Filament\Resources\MeetingDocuments\MeetingDocumentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMeetingDocuments extends ListRecords
{
    protected static string $resource = MeetingDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
