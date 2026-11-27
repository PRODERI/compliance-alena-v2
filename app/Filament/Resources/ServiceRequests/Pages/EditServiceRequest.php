<?php

namespace App\Filament\Resources\ServiceRequests\Pages;

use App\Actions\ServiceRequests\SaveServiceRequest;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Models\ServiceRequest;
use App\Models\ServiceRequestDocument;
use App\Models\ServiceRequestMember;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Corregir una solicitud Pendiente o Rechazada (v1: EditServiceRequestLivewire). Una Rechazada vuelve a Pendiente.
 *
 * @property ServiceRequest $record
 */
class EditServiceRequest extends EditRecord
{
    protected static string $resource = ServiceRequestResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        return [
            ...$data,
            'members' => $this->record->members->map(fn (ServiceRequestMember $member) => $member->only(['type_document', 'identification_number', 'name', 'role']))->all(),
            'documents' => $this->record->documents
                ->filter(fn (ServiceRequestDocument $document) => $document->systemKind() === null)
                ->mapWithKeys(fn (ServiceRequestDocument $document) => [$document->kind => $document->path])
                ->all(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        /** @var ServiceRequest $record */
        return app(SaveServiceRequest::class)->handle($actor, $data, $record);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return ServiceRequestResource::getUrl('index');
    }
}
