<?php

namespace App\Filament\Resources\CatalogItems;

use App\Filament\NavigationGroup;
use App\Filament\Resources\CatalogItems\Pages\ManageCatalogItems;
use App\Filament\Support\SpanishLabels;
use App\Models\CatalogItem;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;
use Livewire\Component;
use UnitEnum;

/**
 * Catálogos de negocio. El valor guardado no se edita (está en los registros); para retirar un ítem se
 * desactiva. Solo lo usa quien tiene root. Cada catálogo se ve en su propia pestaña (ManageCatalogItems).
 */
class CatalogItemResource extends Resource
{
    use SpanishLabels;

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
            Hidden::make('catalog')->default(fn (Component $livewire) => $livewire instanceof ManageCatalogItems ? $livewire->activeCatalog()->value : null),
            TextInput::make('label')->label(__('ui.catalogs.fields.label'))->required()->maxLength(255)
                ->helperText(__('ui.catalogs.fields.label_help'))
                ->live(onBlur: true)
                ->afterStateUpdated(function (?string $state, callable $get, callable $set, string $operation) {
                    if ($operation === 'create' && blank($get('value'))) {
                        $set('value', $state);
                    }
                }),
            Select::make('color')->label(__('ui.catalogs.fields.color'))->placeholder(__('ui.catalogs.colors.none'))
                ->options(collect(self::COLORS)->mapWithKeys(fn (string $color) => [$color => __("ui.catalogs.colors.{$color}")])->all()),
            TextInput::make('sort_order')->label(__('ui.catalogs.fields.sort_order'))->numeric()->default(0)->minValue(0)
                ->helperText(__('ui.catalogs.fields.sort_order_help')),
            Grid::make(1)->schema([
                Toggle::make('is_active')->label(__('ui.catalogs.fields.is_active'))->default(true)
                    ->helperText(__('ui.catalogs.fields.is_active_help')),
                Toggle::make('is_default')->label(__('ui.catalogs.fields.is_default'))
                    ->helperText(__('ui.catalogs.fields.is_default_help')),
            ]),
            Section::make(__('ui.catalogs.advanced'))->description(__('ui.catalogs.advanced_help'))
                ->collapsed()->columnSpanFull()->schema([
                    TextInput::make('value')->label(__('ui.catalogs.fields.value'))->required()->maxLength(255)->disabledOn('edit')
                        ->helperText(__('ui.catalogs.fields.value_help'))
                        ->unique(CatalogItem::class, 'value', ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, callable $get) => $rule->where('catalog', $get('catalog'))),
                    KeyValue::make('settings')->label(__('ui.catalogs.fields.settings'))
                        ->keyLabel(__('ui.catalogs.fields.settings_key'))->valueLabel(__('ui.catalogs.fields.settings_value'))
                        ->helperText(__('ui.catalogs.fields.settings_help')),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->columns([
                TextColumn::make('label')->label(__('ui.catalogs.fields.label'))->searchable()->badge()->color(fn (CatalogItem $record) => $record->color ?? 'gray'),
                TextColumn::make('is_default')->label('')
                    ->formatStateUsing(fn (bool $state) => $state ? __('ui.catalogs.default_badge') : '')
                    ->badge(fn (bool $state) => $state)->color('info'),
                TextColumn::make('is_active')->label(__('ui.catalogs.fields.state'))->badge()
                    ->formatStateUsing(fn (bool $state) => $state ? __('ui.catalogs.fields.is_active') : __('ui.catalogs.unavailable'))
                    ->color(fn (bool $state) => $state ? 'success' : 'gray')
                    ->icon(fn (bool $state) => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedNoSymbol),
                TextColumn::make('value')->label(__('ui.catalogs.fields.value'))->searchable()->fontFamily('mono')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->emptyStateHeading(__('ui.catalogs.empty'))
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
