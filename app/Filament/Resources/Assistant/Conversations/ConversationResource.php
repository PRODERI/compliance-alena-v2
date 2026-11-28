<?php

namespace App\Filament\Resources\Assistant\Conversations;

use App\Filament\NavigationGroup;
use App\Filament\Resources\Assistant\Conversations\Pages\ListConversations;
use App\Filament\Resources\Assistant\Conversations\Pages\ViewConversation;
use App\Filament\Resources\Assistant\Sections\SectionResource;
use App\Filament\Support\SpanishLabels;
use App\Models\Assistant\Conversation;
use App\Models\Assistant\Message;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Lo que la gente le pregunta al asistente, para mejorar el manual. Solo lectura y solo Root. */
class ConversationResource extends Resource
{
    use SpanishLabels;

    protected static ?string $model = Conversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Settings;

    protected static ?int $navigationSort = 62;

    protected static ?string $slug = 'asistente/conversaciones';

    public static function getModelLabel(): string
    {
        return __('assistant.conversations.model');
    }

    public static function getPluralModelLabel(): string
    {
        return __('assistant.conversations.plural');
    }

    public static function getNavigationLabel(): string
    {
        return __('assistant.conversations.nav');
    }

    public static function canViewAny(): bool
    {
        return SectionResource::isRoot();
    }

    public static function canView(Model $record): bool
    {
        return SectionResource::isRoot();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('user.company')->withCount('messages')
            ->addSelect(['first_question' => Message::query()->select('content')
                ->whereColumn('conversation_id', 'assistant_conversations.id')->where('role', Message::USER)->orderBy('id')->limit(1)]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            ViewEntry::make('messages')->hiddenLabel()->columnSpanFull()->view('filament.assistant.conversation'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('first_question')->label(__('assistant.conversations.first_question'))->limit(90)->wrap(),
                TextColumn::make('user.name')->label(__('assistant.conversations.user'))
                    ->formatStateUsing(fn (Conversation $record) => $record->user?->fullName())
                    ->description(fn (Conversation $record) => $record->user?->company?->name),
                TextColumn::make('messages_count')->label(__('assistant.conversations.messages')),
                TextColumn::make('closed_at')->label(__('assistant.conversations.status'))->badge()
                    ->state(fn (Conversation $record) => $record->isClosed() ? __('assistant.conversations.closed') : __('assistant.conversations.open'))
                    ->color(fn (Conversation $record) => $record->isClosed() ? 'gray' : 'success'),
                TextColumn::make('updated_at')->label(__('assistant.conversations.updated'))->since()->sortable(),
            ])
            ->recordActions([
                ViewAction::make()->label(__('assistant.conversations.view')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListConversations::route('/'),
            'view' => ViewConversation::route('/{record}'),
        ];
    }
}
