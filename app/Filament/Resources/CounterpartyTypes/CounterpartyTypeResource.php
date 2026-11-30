<?php

namespace App\Filament\Resources\CounterpartyTypes;

use App\Enums\Catalog;
use App\Enums\DocumentRequirement;
use App\Filament\NavigationGroup;
use App\Filament\Resources\CounterpartyTypes\Pages\CreateCounterpartyType;
use App\Filament\Resources\CounterpartyTypes\Pages\EditCounterpartyType;
use App\Filament\Resources\CounterpartyTypes\Pages\ListCounterpartyTypes;
use App\Filament\Support\SpanishLabels;
use App\Models\CatalogItem;
use App\Models\CounterpartyType;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Tipos de contraparte y qué documentos pide cada uno (oculto / opcional / obligatorio) para cada tipo
 * de persona. Las filas y columnas del editor salen de los catálogos person_types y document_kinds.
 */
class CounterpartyTypeResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = CounterpartyType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Tipos de contraparte';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'tipo de contraparte';

    protected static ?string $pluralModelLabel = 'tipos de contraparte';

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Contraparte')->icon(Heroicon::OutlinedIdentification)->description(__('ui.forms.counterparty'))->columnSpanFull()->columns(4)->schema([
                TextInput::make('label')->label('Nombre visible')->required()->maxLength(255),
                TextInput::make('name')->label('Clave interna')->required()->maxLength(255)
                    ->unique(CounterpartyType::class, 'name', ignoreRecord: true)
                    ->helperText('Se guarda en cada solicitud; no se cambia una vez en uso.')
                    ->disabledOn('edit'),
                TextInput::make('sort_order')->label('Orden')->numeric()->default(0)->minValue(0),
                Toggle::make('is_active')->label('Activa')->default(true)->inline(false),
                Select::make('legal_representative_person_types')->label('Pide representante legal para')->multiple()->columnSpanFull()
                    ->options(fn () => CatalogItem::options(Catalog::PersonTypes))
                    ->helperText('Tipos de persona para los que el cliente debe escribir el representante legal y su identificación. Vacío: no se pide.'),
            ]),
            Section::make('Documentos que se piden')->icon(Heroicon::OutlinedDocumentDuplicate)->columnSpanFull()
                ->description('Para cada tipo de persona, qué documentos ve el cliente al crear la solicitud.')
                ->schema([
                    Tabs::make('person_types')->tabs(fn () => self::documentConfigTabs()),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('label')->label('Nombre')->searchable(),
                TextColumn::make('name')->label('Clave interna')->searchable()->toggleable(isToggledHiddenByDefault: true),
                IconColumn::make('is_active')->label('Activa')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCounterpartyTypes::route('/'),
            'create' => CreateCounterpartyType::route('/create'),
            'edit' => EditCounterpartyType::route('/{record}/edit'),
        ];
    }

    /** @return list<Tab> */
    private static function documentConfigTabs(): array
    {
        $documents = CatalogItem::options(Catalog::DocumentKinds);

        return collect(CatalogItem::options(Catalog::PersonTypes))
            ->map(fn (string $personLabel, string $personType) => Tab::make($personLabel)->columns(3)->schema(
                collect($documents)->map(fn (string $documentLabel, string $document) => Select::make("document_config.{$personType}.{$document}")
                    ->label($documentLabel)
                    ->options(DocumentRequirement::class)
                    ->default(DocumentRequirement::Hidden->value)
                    ->selectablePlaceholder(false)
                )->values()->all()
            ))
            ->values()->all();
    }
}
