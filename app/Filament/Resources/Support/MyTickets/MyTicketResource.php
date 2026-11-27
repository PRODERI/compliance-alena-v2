<?php

namespace App\Filament\Resources\Support\MyTickets;

use App\Enums\Support\TicketStatus;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Support\MyTickets\Pages\ListMyTickets;
use App\Filament\Resources\Support\MyTickets\Pages\ViewMyTicket;
use App\Filament\Resources\Support\SupportUi;
use App\Models\Support\Ticket;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Tickets que abrió el usuario (v1: Support/Client/*). Cualquier usuario autenticado puede pedir soporte. */
class MyTicketResource extends Resource
{
    protected static ?string $model = Ticket::class;

    protected static ?string $slug = 'soporte/mis-tickets';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLifebuoy;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Support;

    protected static ?string $navigationLabel = 'Mis tickets';

    protected static ?string $modelLabel = 'ticket';

    protected static ?string $pluralModelLabel = 'mis tickets';

    protected static bool $hasTitleCaseModelLabel = false;

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('requester_id', SupportUi::actor()->getKey())->with(['category', 'related']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(4)->schema([
                TextEntry::make('subject')->label('Asunto')->columnSpan(2),
                TextEntry::make('category.name')->label('Categoría'),
                TextEntry::make('status')->label('Estado')->badge(),
                TextEntry::make('created_at')->label('Creado')->dateTime('d/m/Y h:i A'),
                TextEntry::make('related.code')->label('Relacionado con')->placeholder('—'),
                TextEntry::make('rating')->label('Tu calificación')->placeholder('—')->formatStateUsing(fn (?int $state) => $state ? "{$state} / 5" : null),
            ]),
            SupportUi::conversation(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->searchable(),
                TextColumn::make('subject')->label('Asunto')->searchable()->limit(60)->wrap(),
                TextColumn::make('category.name')->label('Categoría'),
                TextColumn::make('status')->label('Estado')->badge(),
                TextColumn::make('created_at')->label('Creado')->dateTime('d/m/Y h:i A')->sortable(),
                TextColumn::make('last_activity_at')->label('Última actividad')->since()->sortable(),
            ])
            ->emptyStateHeading('Aún no tienes tickets')
            ->emptyStateDescription('Si necesitas ayuda con la plataforma, crea un ticket y el equipo de soporte te responderá.');
    }

    /** @return list<TicketStatus> */
    public static function openStatuses(): array
    {
        return [...TicketStatus::active(), TicketStatus::Resolved];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyTickets::route('/'),
            'view' => ViewMyTicket::route('/{record}'),
        ];
    }
}
