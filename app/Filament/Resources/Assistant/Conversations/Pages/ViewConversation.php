<?php

namespace App\Filament\Resources\Assistant\Conversations\Pages;

use App\Filament\Resources\Assistant\Conversations\ConversationResource;
use App\Filament\Resources\Assistant\Sections\SectionResource;
use App\Models\Assistant\Conversation;
use App\Models\Assistant\Message;
use App\Models\Assistant\Section;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewConversation extends ViewRecord
{
    protected static string $resource = ConversationResource::class;

    /** Convierte la última pregunta y su respuesta en una sección del manual, para que el asistente la responda mejor a todos. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('toManual')->label(__('assistant.conversations.to_manual'))->icon(Heroicon::OutlinedBookmarkSquare)
                ->modalDescription(__('assistant.conversations.to_manual_help'))
                ->visible(fn () => $this->conversation()->messages()->where('role', Message::ASSISTANT)->exists())
                ->fillForm(function () {
                    $messages = $this->conversation()->messages()->get();
                    $answer = $messages->where('role', Message::ASSISTANT)->last();
                    $question = $messages->where('role', Message::USER)->where('id', '<', $answer?->id)->last();

                    return ['title' => mb_strimwidth((string) $question?->content, 0, 150, '…'), 'body' => (string) $answer?->content];
                })
                ->schema([
                    TextInput::make('title')->label(__('assistant.sections.title'))->required()->maxLength(255),
                    Select::make('permission')->label(__('assistant.sections.permission'))
                        ->options(SectionResource::permissionOptions())->placeholder(__('assistant.sections.everyone'))->searchable(),
                    Textarea::make('body')->label(__('assistant.sections.body'))->required()->rows(10)->maxLength(10000),
                ])
                ->action(function (array $data) {
                    Section::create($data + ['sort_order' => (int) Section::query()->max('sort_order') + 10, 'is_active' => true]);
                    Notification::make()->title(__('assistant.conversations.added'))->success()->send();
                }),
        ];
    }

    private function conversation(): Conversation
    {
        $record = $this->getRecord();
        assert($record instanceof Conversation);

        return $record;
    }
}
