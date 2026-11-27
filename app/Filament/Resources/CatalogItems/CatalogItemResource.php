<?php

namespace App\Filament\Resources\CatalogItems;

use App\Enums\Catalog;
use App\Filament\NavigationGroup;
use App\Filament\Resources\CatalogItems\Pages\ManageCatalogItems;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

/**
 * Catálogos de negocio. El valor guardado no se edita (está en los registros); para retirar un ítem se
 * desactiva. Solo lo usa quien tiene root.
 */
class CatalogItemResource extends Resource
{
    /** Colores de Filament que se pueden usar en etiquetas y badges. */
    private const COLORS = ['gray', 'primary', 'info', 'success', 'warning', 'danger'];

    protected static ?string $model = CatalogItem::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?string $navigationLabel = 'Catálogos';

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'ítem de catálogo';

    protected static ?string $pluralModelLabel = 'catálogos';

    protected static ?string $recordTitleAttribute = 'label';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('catalog')->label('Catálogo')->options(Catalog::class)->required()->disabledOn('edit'),
            TextInput::make('value')->label('Valor guardado')->required()->maxLength(255)->disabledOn('edit')
                ->helperText('Es lo que se guarda en cada registro. No se puede cambiar después.')
                ->unique(CatalogItem::class, 'value', ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, callable $get) => $rule->where('catalog', $get('catalog'))),
            TextInput::make('label')->label('Etiqueta')->required()->maxLength(255),
            Select::make('color')->label('Color')->options(array_combine(self::COLORS, self::COLORS)),
            TextInput::make('sort_order')->label('Orden')->numeric()->default(0)->minValue(0),
            Toggle::make('is_active')->label('Activo')->default(true)->inline(false),
            Toggle::make('is_default')->label('Valor por defecto')->inline(false)
                ->helperText('Solo uno por catálogo.'),
            KeyValue::make('settings')->label('Reglas')->columnSpanFull()
                ->keyLabel('Regla')->valueLabel('Valor')
                ->helperText('Por ejemplo min_length, max_length o numeric para los tipos de documento.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->defaultGroup('catalog')
            ->columns([
                TextColumn::make('label')->label('Etiqueta')->searchable()->badge()->color(fn (CatalogItem $record) => $record->color ?? 'gray'),
                TextColumn::make('value')->label('Valor guardado')->searchable()->fontFamily('mono'),
                TextColumn::make('sort_order')->label('Orden')->sortable(),
                IconColumn::make('is_default')->label('Por defecto')->boolean(),
                IconColumn::make('is_active')->label('Activo')->boolean(),
            ])
            ->filters([
                SelectFilter::make('catalog')->label('Catálogo')->options(Catalog::class),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCatalogItems::route('/'),
        ];
    }
}
