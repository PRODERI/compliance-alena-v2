<?php

namespace App\Filament\Resources\Support\CannedResponses;

use App\Filament\NavigationGroup;
use App\Filament\Resources\Support\CannedResponses\Pages\ManageCannedResponses;
use App\Filament\Resources\Support\SupportUi;
use App\Filament\Support\SpanishLabels;
use App\Models\Support\CannedResponse;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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

/** Respuestas predefinidas que el equipo inserta al responder un ticket (v1: Support/Admin/CannedResponses). */
class CannedResponseResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = CannedResponse::class;

    protected static ?string $slug = 'soporte/respuestas-predefinidas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleBottomCenterText;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?string $navigationLabel = 'Respuestas predefinidas';

    protected static ?string $modelLabel = 'respuesta predefinida';

    protected static ?string $pluralModelLabel = 'respuestas predefinidas';

    protected static ?int $navigationSort = 21;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('title')->label('Título')->required()->maxLength(120),
            Textarea::make('body')->label('Texto')->required()->rows(6)->maxLength(10000),
            Toggle::make('active')->label('Activa')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->label('Título')->searchable()->sortable(),
                TextColumn::make('body')->label('Texto')->limit(80),
                IconColumn::make('active')->label('Activa')->boolean(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withAuthor(array $data): array
    {
        return $data + ['created_by' => SupportUi::actor()->getKey()];
    }

    public static function getPages(): array
    {
        return ['index' => ManageCannedResponses::route('/')];
    }
}
