<?php

namespace App\Filament\Resources\Users;

use App\Enums\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\SpanishLabels;
use App\Models\Company;
use App\Models\CounterpartyType;
use App\Models\Role;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class UserResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?string $recordTitleAttribute = 'email';

    /**
     * Para el equipo interno el menú solo tiene sentido si puede gestionar al equipo interno (Root): quien solo
     * gestiona clientes (Oficial, soporte administrativo) lo hace desde Clientes → Ver usuarios.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return parent::shouldRegisterNavigation() && (! self::actor()->isStaff() || self::actor()->managesAllUsers());
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = self::actor()->managedCompanyIds();

        return parent::getEloquentQuery()
            ->with(['company', 'roles'])
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('company_id', $ids));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents());
    }

    /**
     * Campos del usuario. Con $company (Clientes → Ver usuarios) la empresa queda fija y no se muestra. Los roles que
     * se ofrecen dependen de la empresa: propia → roles internos; cliente → roles de cliente.
     *
     * @return list<Section>
     */
    public static function formComponents(?Company $company = null): array
    {
        $companyOf = fn (Get $get) => $company ?? Company::query()->find($get('company_id'));

        return [
            Section::make('Datos del usuario')->icon(Heroicon::OutlinedUserCircle)->description(__('ui.forms.user'))->aside()->columnSpanFull()->columns(2)->schema([
                TextInput::make('name')->label('Nombre')->required()->maxLength(100),
                TextInput::make('lastname')->label('Apellido')->required()->maxLength(100),
                TextInput::make('email')->label('Correo electrónico')->email()->required()->maxLength(255)
                    ->unique(User::class, 'email', ignoreRecord: true),
                Select::make('company_id')->label('Empresa')->required()->searchable()->live()
                    ->options(fn () => static::companyOptions())
                    ->default(fn () => array_key_exists((string) self::actor()->company_id, static::companyOptions()) ? self::actor()->company_id : null)
                    ->afterStateUpdated(fn (Set $set) => $set('role_id', null))
                    ->visible(fn () => $company === null && count(static::companyOptions()) > 1),
                Select::make('role_id')->label('Rol')->required()->live()
                    ->options(fn (Get $get) => self::actor()->assignableRolesFor($companyOf($get))->mapWithKeys(fn (Role $role) => [$role->id => $role->displayName()])->all()),
                Toggle::make('is_active')->label('Activo')->default(true)->inline(false),
                Toggle::make('can_view_all_actas')->label('Ver todas las actas')->inline(false)
                    ->helperText('Si no, solo ve las actas que creó.')
                    ->visible(fn (Get $get) => self::roleGrants($get('role_id'), Permission::ActasIndex)),
            ]),
            Section::make('Información adicional')->icon(Heroicon::OutlinedPhone)->description(__('ui.forms.user_contact'))->aside()->columnSpanFull()->statePath('profile')->schema([
                Grid::make(3)->schema([
                    TextInput::make('department')->label('Área')->required()->maxLength(100),
                    TextInput::make('workstation')->label('Cargo')->required()->maxLength(100),
                    TextInput::make('mobile')->label('Teléfono')->tel()->required()
                        ->regex(config('compliance.mobile_pattern'))
                        ->validationMessages(['regex' => 'Escriba un celular de 10 dígitos, con indicativo opcional.']),
                ]),
            ]),
            Section::make('Contrapartes que puede usar')->icon(Heroicon::OutlinedUsers)->aside()->columnSpanFull()
                ->description('Tipos de contraparte que este usuario puede elegir al crear una solicitud.')
                ->visible(fn (Get $get) => self::roleGrants($get('role_id'), Permission::ServiceRequests))
                ->schema([
                    Select::make('counterparties')->hiddenLabel()->multiple()->searchable()
                        ->options(fn () => CounterpartyType::query()->where('is_active', true)->orderBy('sort_order')->pluck('label', 'name')->all()),
                ]),
            Section::make('Empresas asignadas')->icon(Heroicon::OutlinedBuildingOffice)->aside()->columnSpanFull()
                ->description('Clientes que puede ver y atender.')
                ->visible(fn (Get $get) => self::roleGrants($get('role_id'), Permission::ScopeAssignedCompanies))
                ->schema([
                    Select::make('assigned_companies')->hiddenLabel()->multiple()->searchable()
                        ->options(fn () => Company::query()->where('is_internal', false)->orderBy('name')->pluck('name', 'id')->all()),
                ]),
        ];
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('lastname')->label('Apellido')->searchable()->sortable(),
                TextColumn::make('email')->label('Correo')->searchable()->sortable(),
                TextColumn::make('company.name')->label('Empresa')->searchable()->sortable()->toggleable(),
                TextColumn::make('roles.title')->label('Rol')->badge(),
                IconColumn::make('is_active')->label('Activo')->boolean(),
                TextColumn::make('created_at')->label('Creado')->dateTime('d/m/Y')->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('name')
            ->filters([
                SelectFilter::make('roles')->label('Rol')->relationship('roles', 'title')->preload(),
                SelectFilter::make('company_id')->label('Empresa')->options(fn () => static::companyOptions())->searchable()
                    ->visible(fn () => self::actor()->managedCompanyIds() !== [self::actor()->company_id]),
                TernaryFilter::make('is_active')->label('Activo'),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('toggleActive')
                    ->label(fn (User $record) => $record->is_active ? 'Desactivar' : 'Activar')
                    ->icon(fn (User $record) => $record->is_active ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                    ->color(fn (User $record) => $record->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (User $record) => ! $record->is(self::actor()) && Gate::allows('deactivate', $record))
                    ->action(function (User $record) {
                        $record->update(['is_active' => ! $record->is_active]);
                        Notification::make()->success()->title($record->is_active ? 'Usuario activado' : 'Usuario desactivado')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }

    /**
     * Empresas que se pueden elegir aquí (Usuarios). El equipo interno solo crea usuarios del equipo interno: los de
     * cada cliente se crean en Clientes → Ver usuarios. Un usuario de cliente (Admin) solo ve su empresa.
     *
     * @return array<string, string>
     */
    public static function companyOptions(): array
    {
        $ids = self::actor()->managedCompanyIds();

        return Company::query()
            ->when($ids !== null, fn (Builder $query) => $query->whereIn('id', $ids))
            ->when(self::actor()->isStaff() || self::actor()->managesAllUsers(), fn (Builder $query) => $query->where('is_internal', true))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    private static function roleGrants(mixed $roleId, Permission $permission): bool
    {
        return filled($roleId)
            && (bool) Role::query()->whereKey($roleId)->first()?->hasPermissionTo($permission->value);
    }

    private static function actor(): User
    {
        /** @var User */
        return auth()->user();
    }
}
