<?php

namespace App\Models\Assistant;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un mensaje de la conversación: role 'user' (la pregunta) o 'assistant' (la respuesta). */
#[Fillable(['conversation_id', 'role', 'content', 'provider', 'model'])]
class Message extends Model
{
    protected $table = 'assistant_messages';

    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
