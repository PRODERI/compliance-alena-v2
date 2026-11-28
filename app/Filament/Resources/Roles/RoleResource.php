<?php

namespace App\Filament\Resources\Roles;

use App\Enums\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Support\SpanishLabels;
use App\Models\Role;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Permission as PermissionModel;
use UnitEnum;

/** Roles y su matriz de permisos, editables por quien tiene root. Un rol con usuarios no se borra. */
class RoleResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Roles y permisos';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'rol';

    protected static ?string $pluralModelLabel = 'roles y permisos';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount(['users', 'permissions']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Rol')->icon(Heroicon::OutlinedShieldCheck)->description(__('ui.forms.role'))->columnSpanFull()->columns(3)->schema([
                TextInput::make('title')->label('Nombre visible')->required()->maxLength(255),
                TextInput::make('name')->label('Clave')->required()->maxLength(255)
                    ->unique(Role::class, 'name', ignoreRecord: true)
                    ->helperText('Identifica el rol en la migración de datos; no se cambia después de crearlo.')
                    ->disabledOn('edit'),
                Toggle::make('is_client_role')->label('Rol de cliente')->inline(false)
                    ->helperText('Se puede asignar a usuarios de empresas cliente.'),
                TextInput::make('guard_name')->default('web')->hidden()->dehydratedWhenHidden(),
            ]),
            Section::make('Permisos')->icon(Heroicon::OutlinedKey)->columnSpanFull()->schema([
                CheckboxList::make('permissions')->hiddenLabel()
                    ->relationship('permissions', 'name')
                    ->getOptionLabelFromRecordUsing(fn (PermissionModel $record) => Permission::tryFrom($record->name)?->getLabel() ?? $record->name)
                    ->descriptions(fn () => PermissionModel::query()->pluck('name', 'id')
                        ->map(fn (string $name) => Permission::tryFrom($name)?->getDescription())->filter()->all())
                    ->columns(2)->searchable()->bulkToggleable(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('title')->label('Nombre')->searchable(),
                TextColumn::make('name')->label('Clave')->searchable()->toggleable(),
                IconColumn::make('is_client_role')->label('De cliente')->boolean(),
                TextColumn::make('permissions_count')->label('Permisos'),
                TextColumn::make('users_count')->label('Usuarios'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (Role $record) => $record->users()->doesntExist()),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
