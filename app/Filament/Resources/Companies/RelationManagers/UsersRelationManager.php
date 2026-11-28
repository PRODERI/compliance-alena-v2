<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Actions\Users\SaveUser;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Users\UserResource;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * Usuarios del cliente (Clientes → Ver usuarios): se crean y se editan aquí mismo, con la empresa fija y solo roles
 * de cliente, sin pasar por Usuarios (equipo interno). Mismo formulario y mismas reglas (SaveUser). No se muestran
 * al editar los datos del cliente: allí solo van los datos de la empresa.
 */
class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Usuarios';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var Company $ownerRecord */
        return $pageClass !== EditCompany::class
            && Gate::allows('viewAny', User::class) && (auth()->user()?->managesCompany($ownerRecord->id) ?? false);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->modifyQueryUsing(fn ($query) => $query->with('roles', 'profile'))
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('lastname')->label('Apellido')->searchable()->sortable(),
                TextColumn::make('email')->label('Correo')->searchable(),
                TextColumn::make('profile.workstation')->label('Cargo')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('profile.department')->label('Área')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('profile.mobile')->label('Teléfono')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('roles.title')->label('Rol')->badge()->color('gray'),
                TextColumn::make('is_active')->label('Estado')->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? __('ui.companies.active') : __('ui.companies.inactive'))
                    ->color(fn (bool $state) => $state ? 'success' : 'gray')
                    ->icon(fn (bool $state) => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedNoSymbol),
                TextColumn::make('created_at')->label('Creado')->dateTime('d/m/Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->emptyStateHeading(__('ui.companies.empty'))
            ->emptyStateDescription(__('ui.companies.empty_help'))
            ->headerActions([
                Action::make('create')
                    ->label('Nuevo usuario')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->modalHeading(fn () => __('ui.companies.new_user', ['company' => $this->company()->name]))
                    ->modalWidth(Width::FiveExtraLarge)
                    ->modalSubmitActionLabel('Crear usuario')
                    ->visible(fn () => Gate::allows('create', User::class))
                    ->schema(fn () => UserResource::formComponents($this->company()))
                    ->action(function (array $data) {
                        app(SaveUser::class)->handle(self::actor(), [...$data, 'company_id' => $this->company()->id]);
                        Notification::make()->success()->title('Usuario creado. Le enviamos un correo para que cree su contraseña.')->send();
                    }),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Editar')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->modalHeading(fn (User $record) => __('ui.companies.edit_user', ['name' => $record->fullName()]))
                    ->modalWidth(Width::FiveExtraLarge)
                    ->modalSubmitActionLabel('Guardar cambios')
                    ->visible(fn (User $record) => Gate::allows('update', $record))
                    ->schema(fn () => UserResource::formComponents($this->company()))
                    ->fillForm(fn (User $record) => [
                        ...$record->only(['name', 'lastname', 'email', 'is_active', 'can_view_all_actas']),
                        'role_id' => $record->roles()->value('id'),
                        'profile' => $record->profile?->only(['department', 'workstation', 'mobile']) ?? [],
                        'counterparties' => $record->counterparties()->pluck('counterparty')->all(),
                        'assigned_companies' => $record->assignedCompanies()->pluck('companies.id')->all(),
                    ])
                    ->action(function (User $record, array $data) {
                        app(SaveUser::class)->handle(self::actor(), [...$data, 'company_id' => $this->company()->id], $record);
                        Notification::make()->success()->title('Usuario actualizado')->send();
                    }),
            ]);
    }

    private function company(): Company
    {
        /** @var Company */
        return $this->getOwnerRecord();
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
