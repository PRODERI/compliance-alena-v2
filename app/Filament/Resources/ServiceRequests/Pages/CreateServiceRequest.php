<?php

namespace App\Filament\Resources\ServiceRequests\Pages;

use App\Actions\ServiceRequests\SaveServiceRequest;
use App\Filament\Resources\ServiceRequests\Schemas\ServiceRequestForm;
use App\Filament\Resources\ServiceRequests\ServiceRequestResource;
use App\Filament\Support\HasHelpText;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Database\Eloquent\Model;

class CreateServiceRequest extends CreateRecord
{
    use HasHelpText;
    use HasWizard;

    protected static string $help = 'create_service_request';

    protected static string $resource = ServiceRequestResource::class;

    protected static bool $canCreateAnother = false;

    /** @return list<Step> */
    public function getSteps(): array
    {
        return ServiceRequestForm::steps();
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return app(SaveServiceRequest::class)->handle($actor, $data);
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('ui.steps.review.submit'));
    }

    protected function getRedirectUrl(): string
    {
        return ServiceRequestResource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Solicitud enviada con éxito.';
    }
}
