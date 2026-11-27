<?php

namespace App\Filament\Resources\ClientDataViews;

use App\Filament\NavigationGroup;
use App\Filament\Resources\ClientDataViews\Pages\ManageClientDataViews;
use App\Models\ClientDataView;
use App\Models\Company;
use App\Services\ClientViews\ClientViewSync;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Vistas de base de datos por cliente (D10, P12). Cada cambio se aplica a la base en el momento; el acceso
 * de cada cliente (usuario MySQL, IP, TLS) lo configura una persona: ver docs/vistas-por-cliente.md.
 */
class ClientDataViewResource extends Resource
{
    protected static ?string $model = ClientDataView::class;

    protected static ?string $slug = 'vistas-por-cliente';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCircleStack;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Vistas por cliente';

    protected static ?int $navigationSort = 60;

    protected static ?string $modelLabel = 'vista por cliente';

    protected static ?string $pluralModelLabel = 'vistas por cliente';

    protected static bool $hasTitleCaseModelLabel = false;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('view_name')->label('Nombre de la vista')->required()->maxLength(64)
                ->regex(ClientDataView::NAME_PATTERN)
                ->validationMessages(['regex' => 'Debe empezar por view_ y usar solo minúsculas, números y guion bajo.'])
                ->unique(ignoreRecord: true)->disabledOn('edit')
                ->helperText('Es el nombre que usa el cliente en sus consultas. No se puede cambiar después.'),
            Select::make('company_id')->label('Empresa')->required()->searchable()
                ->options(fn () => Company::query()->orderBy('name')->pluck('name', 'id')->all()),
            Toggle::make('is_active')->label('Activa')->default(true)->inline(false)
                ->helperText('Al desactivarla se borra la vista de la base; el cliente deja de ver datos.'),
            Textarea::make('notes')->label('Notas')->rows(3)->columnSpanFull()
                ->helperText('Quién la consume y desde dónde. Sin contraseñas.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('view_name')
            ->modifyQueryUsing(fn ($query) => $query->with('company'))
            ->columns([
                TextColumn::make('view_name')->label('Vista')->fontFamily('mono')->searchable(),
                TextColumn::make('company.name')->label('Empresa')->searchable(),
                IconColumn::make('is_active')->label('Activa')->boolean(),
                TextColumn::make('updated_at')->label('Actualizada')->since(),
            ])
            ->recordActions([
                EditAction::make()->after(fn (ClientDataView $record) => self::apply($record)),
                DeleteAction::make()->after(fn (ClientDataView $record) => app(ClientViewSync::class)->drop($record->view_name)),
            ]);
    }

    /** Aplica el registro en la base: crea o reemplaza la vista, o la quita si quedó inactiva. */
    public static function apply(ClientDataView $view): void
    {
        $sync = app(ClientViewSync::class);

        $view->is_active ? $sync->create($view) : $sync->drop($view->view_name);
    }

    public static function getPages(): array
    {
        return ['index' => ManageClientDataViews::route('/')];
    }
}
