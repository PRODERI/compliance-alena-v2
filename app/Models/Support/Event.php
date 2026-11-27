<?php

namespace App\Models\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'support_ticket_events';

    protected $fillable = ['ticket_id', 'actor_id', 'type', 'from_value', 'to_value', 'meta'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    /** @return BelongsTo<Ticket, $this> */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class, 'ticket_id');
    }

    /** Null cuando el evento lo generó el sistema (cierre automático, etc.). */
    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
