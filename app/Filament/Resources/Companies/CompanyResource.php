<?php

namespace App\Filament\Resources\Companies;

use App\Enums\Catalog;
use App\Enums\Permission;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Companies\Pages\ViewCompany;
use App\Filament\Resources\Companies\RelationManagers\UsersRelationManager;
use App\Filament\Support\SpanishLabels;
use App\Models\CatalogItem;
use App\Models\Company;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Clientes (v1: Admin\Clients y Oficial\Clients). El Oficial ve solo sus empresas asignadas; quien no
 * tiene operador.client.edit las ve en modo lectura. Sin tarifas por tipo de prueba (poligrafía, D2).
 */
class CompanyResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Clientes';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getEloquentQuery(): Builder
    {
        /** @var User $user */
        $user = auth()->user();

        return Company::constrainToVisible(parent::getEloquentQuery()->withCount('users'), $user);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Empresa')->icon(Heroicon::OutlinedBuildingOffice2)->description(__('ui.forms.company'))->aside()->columnSpanFull()->columns(3)->schema([
                Select::make('identification_type')->label('Tipo de identificación')->required()
                    ->options(fn () => CatalogItem::options(Catalog::CompanyIdentificationTypes))
                    ->default(fn () => CatalogItem::defaultValue(Catalog::CompanyIdentificationTypes)),
                TextInput::make('nit')->label('Número de identificación')->required()->maxLength(50),
                TextInput::make('name')->label('Razón social o nombre')->required()->maxLength(255)
                    ->dehydrateStateUsing(fn (string $state) => mb_strtoupper(trim($state))),
                TextInput::make('email')->label('Correo corporativo')->email()->maxLength(255),
                TextInput::make('phone')->label('Teléfono')->tel()->maxLength(50),
                TextInput::make('address')->label('Dirección')->maxLength(255),
                TextInput::make('country')->label('Departamento')->maxLength(255),
                TextInput::make('city')->label('Ciudad')->maxLength(255),
                Toggle::make('is_active')->label('Activa')->default(true)->inline(false),
                Toggle::make('is_internal')->label('Empresa propia')->inline(false)
                    ->helperText('No aparece en la lista de clientes.')
                    ->visible(fn () => auth()->user()?->checkPermissionTo(Permission::Root->value) ?? false),
            ]),
            Section::make('Condiciones comerciales')->icon(Heroicon::OutlinedDocumentText)->description(__('ui.forms.company_terms'))->aside()->columnSpanFull()->columns(2)->schema([
                TextInput::make('billing_time')->label('Tiempo de facturación')->maxLength(255),
                TextInput::make('payment_days')->label('Días de pago')->maxLength(255),
                Textarea::make('contract')->label('Contrato del servicio')->rows(3)->columnSpanFull(),
            ]),
            Section::make(__('ui.forms.officers_title'))->icon(Heroicon::OutlinedShieldCheck)->description(__('ui.forms.officers'))->aside()->columnSpanFull()->columns(2)
                ->visible(fn (?Company $record) => ! ($record->is_internal ?? false))
                ->schema([
                    Select::make('complianceOfficers')->label(__('ui.forms.officers_assigned'))->multiple()->searchable()->preload()->live()
                        ->relationship('complianceOfficers', 'name', fn (Builder $query) => $query->where('is_active', true)
                            ->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->where('name', Permission::ScopeAssignedCompanies->value))
                            ->orderBy('name'))
                        ->getOptionLabelFromRecordUsing(fn (User $user) => $user->fullName())
                        ->afterStateUpdated(fn (Get $get, Set $set, ?Company $record) => array_key_exists((string) $get('concept_signer_id'), self::signerOptions((array) $get('complianceOfficers'), $record))
                            ? null : $set('concept_signer_id', null)),
                    Select::make('concept_signer_id')->label(__('ui.forms.officers_signer'))
                        ->helperText(__('ui.forms.officers_signer_help'))
                        ->options(fn (Get $get, ?Company $record) => self::signerOptions((array) $get('complianceOfficers'), $record))
                        ->disabled(fn (Get $get, ?Company $record) => self::signerOptions((array) $get('complianceOfficers'), $record) === []),
                ]),
            Section::make('Servicios contratados')->icon(Heroicon::OutlinedClipboardDocumentCheck)->aside()->columnSpanFull()
                ->description('Tipos de servicio que la empresa puede solicitar y su tarifa.')
                ->schema([
                    Repeater::make('services')->hiddenLabel()->relationship()->columns(2)
                        ->addActionLabel('Agregar servicio')
                        ->schema([
                            Select::make('service_type')->label('Servicio')->required()->distinct()
                                ->options(fn () => CatalogItem::options(Catalog::ServiceTypes)),
                            TextInput::make('price')->label('Tarifa')->numeric()->prefix('$')->minValue(0),
                        ]),
                ]),
        ]);
    }

    /**
     * Quién puede firmar los conceptos: los oficiales asignados y los administradores activos del propio
     * cliente (quienes ven las solicitudes de su empresa).
     *
     * @param  array<int, string>  $officers
     * @return array<string, string>
     */
    private static function signerOptions(array $officers, ?Company $company): array
    {
        return User::query()
            ->where(fn (Builder $query) => $query->whereIn('id', $officers)
                ->when($company?->exists, fn (Builder $query) => $query->orWhere(fn (Builder $admins) => $admins
                    ->where('company_id', $company?->id)
                    ->where('is_active', true)
                    ->whereHas('roles.permissions', fn (Builder $permissions) => $permissions->where('name', Permission::ScopeCompanyRequests->value)))))
            ->orderBy('name')->get()
            ->mapWithKeys(fn (User $user) => [$user->id => $user->fullName()])->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('nit')->label('Identificación')->searchable()->sortable(),
                TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('email')->label('Correo')->searchable()->toggleable(),
                TextColumn::make('phone')->label('Teléfono')->toggleable(),
                TextColumn::make('city')->label('Ciudad')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('users_count')->label('Usuarios')->sortable(),
                IconColumn::make('is_active')->label('Activa')->boolean(),
            ])
            ->defaultSort('name')
            ->filters([
                TernaryFilter::make('is_active')->label('Activa'),
            ])
            ->recordActions([
                ViewAction::make()->label(__('ui.companies.view_users'))->icon(Heroicon::OutlinedUsers),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            UsersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'view' => ViewCompany::route('/{record}'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
