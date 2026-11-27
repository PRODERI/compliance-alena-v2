<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\Users\SaveUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/** @property User $record */
class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $user = $this->record;

        return [
            ...$data,
            'role_id' => $user->roles()->value('id'),
            'profile' => $user->profile?->only(['department', 'workstation', 'mobile']) ?? [],
            'counterparties' => $user->counterparties()->pluck('counterparty')->all(),
            'assigned_companies' => $user->assignedCompanies()->pluck('companies.id')->all(),
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        /** @var User $record */
        return app(SaveUser::class)->handle($actor, $data, $record);
    }
}
