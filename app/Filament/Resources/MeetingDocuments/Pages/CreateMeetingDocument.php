<?php

namespace App\Filament\Resources\MeetingDocuments\Pages;

use App\Actions\Meetings\SaveMeeting;
use App\Filament\Resources\MeetingDocuments\MeetingDocumentResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateMeetingDocument extends CreateRecord
{
    protected static string $resource = MeetingDocumentResource::class;

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return app(SaveMeeting::class)->handle($actor, $data);
    }

    protected function getRedirectUrl(): string
    {
        return MeetingDocumentResource::getUrl('index');
    }
}
