<?php

namespace App\Models;

use Database\Factories\MeetingAssistantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Asistente a actas (assistants en v1).
 *
 * @property-read MeetingSignature|null $signature Firma, cuando se carga por la relación de asistentes o actas.
 */
#[Fillable(['fullname', 'position', 'email'])]
class MeetingAssistant extends Model
{
    /** @use HasFactory<MeetingAssistantFactory> */
    use HasFactory;

    /** @return BelongsToMany<MeetingDocument, $this, MeetingSignature, 'signature'> */
    public function meetingDocuments(): BelongsToMany
    {
        return $this->belongsToMany(MeetingDocument::class, 'meeting_signatures')
            ->using(MeetingSignature::class)
            ->as('signature')
            ->withPivot(['id', 'type', 'approved', 'ip_address', 'browser', 'device', 'comment', 'approval_date'])
            ->withTimestamps();
    }
}
