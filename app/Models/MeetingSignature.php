<?php

namespace App\Models;

use App\Enums\MeetingAssistantType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/** Firma de un asistente en un acta (assistant_metting_document en v1). approved: null pendiente, true aprobó, false rechazó. */
#[Fillable(['meeting_assistant_id', 'meeting_document_id', 'type', 'approved', 'ip_address', 'browser', 'device', 'comment', 'approval_date'])]
class MeetingSignature extends Pivot
{
    protected $table = 'meeting_signatures';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'type' => MeetingAssistantType::class,
            'approved' => 'boolean',
            'approval_date' => 'datetime',
        ];
    }

    /** @return BelongsTo<MeetingAssistant, $this> */
    public function assistant(): BelongsTo
    {
        return $this->belongsTo(MeetingAssistant::class, 'meeting_assistant_id');
    }

    /** @return BelongsTo<MeetingDocument, $this> */
    public function meetingDocument(): BelongsTo
    {
        return $this->belongsTo(MeetingDocument::class);
    }
}
