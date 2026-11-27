<?php

namespace App\Filament\Resources\Companies\RelationManagers;

use App\Filament\Resources\Users\UserResource;
use App\Models\Company;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/** Usuarios del cliente. Se crean y editan con el mismo formulario y las mismas reglas de Usuarios. */
class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Usuarios';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        /** @var Company $ownerRecord */
        return Gate::allows('viewAny', User::class) && (auth()->user()?->managesCompany($ownerRecord->id) ?? false);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->modifyQueryUsing(fn ($query) => $query->with('roles', 'profile'))
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable(),
                TextColumn::make('lastname')->label('Apellido')->searchable(),
                TextColumn::make('email')->label('Correo')->searchable(),
                TextColumn::make('profile.workstation')->label('Cargo')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('roles.title')->label('Rol')->badge(),
                IconColumn::make('is_active')->label('Activo')->boolean(),
            ])
            ->headerActions([
                Action::make('create')
                    ->label('Nuevo usuario')
                    ->icon(Heroicon::OutlinedUserPlus)
                    ->visible(fn () => Gate::allows('create', User::class))
                    ->url(fn () => UserResource::getUrl('create', ['empresa' => $this->getOwnerRecord()->getKey()])),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Editar')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (User $record) => Gate::allows('update', $record))
                    ->url(fn (User $record) => UserResource::getUrl('edit', ['record' => $record])),
            ]);
    }
}
