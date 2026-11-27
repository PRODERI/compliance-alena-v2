<?php

namespace App\Filament\Resources\MeetingDocuments\Pages;

use App\Actions\Meetings\SaveMeeting;
use App\Filament\Resources\MeetingDocuments\MeetingDocumentResource;
use App\Models\MeetingAssistant;
use App\Models\MeetingDocument;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Editar un acta reinicia sus firmas (como v1): hay que volver a enviar las solicitudes.
 *
 * @property MeetingDocument $record
 */
class EditMeetingDocument extends EditRecord
{
    protected static string $resource = MeetingDocumentResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            'date' => $this->record->date?->format('Y-m-d'),
            'assistants' => $this->record->assistants->map(fn (MeetingAssistant $a) => [
                'fullname' => $a->fullname, 'position' => $a->position, 'email' => $a->email, 'type' => $a->signature?->type,
            ])->all(),
            'evidences' => $this->record->evidences()->pluck('path')->all(),
            'evidence_names' => $this->record->evidences()->pluck('original_name', 'path')->all(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        /** @var MeetingDocument $record */
        return app(SaveMeeting::class)->handle($actor, $data, $record);
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Acta guardada. Las firmas se reiniciaron: vuelva a enviar las solicitudes.';
    }
}
