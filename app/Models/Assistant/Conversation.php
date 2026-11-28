<?php

namespace App\Models\Assistant;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conversación con el asistente. Se cierra sola tras un tiempo sin actividad (closed_at) con un mensaje de
 * despedida; la siguiente pregunta empieza una conversación nueva.
 *
 * @property Carbon|null $closed_at
 */
#[Fillable(['user_id', 'closed_at'])]
class Conversation extends Model
{
    protected $table = 'assistant_conversations';

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** Lleva más del tiempo configurado sin mensajes y sigue abierta. */
    public function isIdle(): bool
    {
        return ! $this->isClosed()
            && $this->updated_at !== null
            && $this->updated_at->lte(now()->subMinutes(max(1, Setting::int('auto_close_minutes'))));
    }

    /** Agrega el mensaje de despedida y la marca como terminada. */
    public function close(): void
    {
        $this->messages()->create(['role' => Message::ASSISTANT, 'content' => (string) Setting::get('closing_text')]);
        $this->forceFill(['closed_at' => now()])->save();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }
}
