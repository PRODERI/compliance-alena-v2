<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\SaveUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** Desde la ficha de un cliente se llega con ?empresa={id} para crear un usuario de esa empresa. */
    protected function afterFill(): void
    {
        $company = request()->query('empresa');

        if (is_string($company) && array_key_exists($company, UserResource::companyOptions())) {
            $this->data['company_id'] = $company;
        }
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        return app(SaveUser::class)->handle($actor, $data);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Usuario creado. Le enviamos un correo para que cree su contraseña.';
    }
}
