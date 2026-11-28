<?php

namespace App\Filament\Resources\Assistant\Conversations\Pages;

use App\Filament\Resources\Assistant\Conversations\ConversationResource;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Contracts\Support\Htmlable;

class ListConversations extends ListRecords
{
    protected static string $resource = ConversationResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return __('assistant.conversations.help');
    }
}
