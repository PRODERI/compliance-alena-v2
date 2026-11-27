<?php

namespace App\Filament\Resources\Support\Categories;

use App\Filament\NavigationGroup;
use App\Filament\Resources\Support\Categories\Pages\ManageCategories;
use App\Filament\Support\SpanishLabels;
use App\Models\Support\Category;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Categorías de tickets y sus campos adicionales (v1: Support/Admin/Categories). */
class CategoryResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = Category::class;

    protected static ?string $slug = 'soporte/categorias';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?string $navigationLabel = 'Categorías de soporte';

    protected static ?string $modelLabel = 'categoría';

    protected static ?string $pluralModelLabel = 'categorías de soporte';

    protected static ?int $navigationSort = 20;

    /** Tipos de campo que entiende TicketService al validar los datos adicionales. */
    public const FIELD_TYPES = [
        'text' => 'Texto',
        'textarea' => 'Texto largo',
        'select' => 'Lista',
        'number' => 'Número',
        'email' => 'Correo',
        'date' => 'Fecha',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nombre')->required()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('first_response_hours')->label('Horas hábiles para primera respuesta')
                ->numeric()->integer()->required()->minValue(1)->maxValue(720)->default(4),
            TextInput::make('sort_order')->label('Orden')->numeric()->integer()->minValue(0)->maxValue(65535)->default(0),
            Toggle::make('active')->label('Activa')->default(true)->inline(false),
            Repeater::make('form_fields')->label('Campos adicionales')->defaultItems(0)->addActionLabel('Agregar campo')
                ->helperText('Se le piden al usuario al crear un ticket de esta categoría.')
                ->maxItems(15)->columnSpanFull()->columns(2)
                ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail) {
                    $keys = array_column((array) $value, 'key');
                    if (count($keys) !== count(array_unique($keys))) {
                        $fail('Las claves de los campos deben ser únicas.');
                    }
                }])
                ->schema([
                    TextInput::make('key')->label('Clave')->required()->maxLength(40)
                        ->regex('/^[a-z_]+$/')->validationMessages(['regex' => 'Solo minúsculas y guion bajo.']),
                    TextInput::make('label')->label('Etiqueta')->required()->maxLength(120),
                    Select::make('type')->label('Tipo')->required()->default('text')->live()->options(self::FIELD_TYPES),
                    Toggle::make('required')->label('Obligatorio')->inline(false),
                    TagsInput::make('options')->label('Opciones')->columnSpanFull()
                        ->visible(fn (Get $get): bool => $get('type') === 'select')
                        ->required(fn (Get $get): bool => $get('type') === 'select'),
                ])
                ->dehydrateStateUsing(fn (?array $state) => self::cleanFields((array) $state)),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('tickets'))
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                TextColumn::make('first_response_hours')->label('1ª respuesta (h)')->sortable(),
                TextColumn::make('form_fields')->label('Campos adicionales')
                    ->state(fn (Category $record) => count((array) $record->form_fields)),
                TextColumn::make('sort_order')->label('Orden')->sortable(),
                TextColumn::make('tickets_count')->label('Tickets'),
                IconColumn::make('active')->label('Activa')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('toggle')
                    ->label(fn (Category $record): string => $record->active ? 'Desactivar' : 'Activar')
                    ->icon(Heroicon::OutlinedPower)->requiresConfirmation()
                    ->action(fn (Category $record) => $record->update(['active' => ! $record->active])),
                DeleteAction::make(),
            ]);
    }

    /**
     * Deja cada campo con la forma que espera TicketService (sin opciones si no es lista).
     *
     * @param  array<mixed>  $fields
     * @return list<array<string, mixed>>
     */
    public static function cleanFields(array $fields): array
    {
        return array_values(array_map(fn (array $f) => array_filter([
            'key' => $f['key'] ?? null,
            'label' => $f['label'] ?? null,
            'type' => $f['type'] ?? 'text',
            'required' => (bool) ($f['required'] ?? false),
            'options' => ($f['type'] ?? null) === 'select' ? array_values((array) ($f['options'] ?? [])) : null,
        ], fn ($v) => $v !== null), array_filter($fields, 'is_array')));
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }
}
