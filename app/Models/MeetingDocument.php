<?php

namespace App\Models;

use App\Enums\MeetingSignatureStatus;
use Database\Factories\MeetingDocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Acta de reunión (metting_documents en v1).
 *
 * @property MeetingSignatureStatus $signature_status
 * @property Carbon|null $date
 * @property-read MeetingSignature|null $signature Firma, cuando se carga por la relación de asistentes o actas.
 */
#[Fillable([
    'code', 'name', 'date', 'date_start', 'date_end', 'modality', 'objective', 'work_schedule',
    'performed_activities', 'conclusions_and_commitments', 'company_id', 'user_id', 'signature_status',
])]
class MeetingDocument extends Model
{
    /** @use HasFactory<MeetingDocumentFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'signature_status' => MeetingSignatureStatus::class,
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<MeetingSignature, $this> */
    public function signatures(): HasMany
    {
        return $this->hasMany(MeetingSignature::class);
    }

    /** @return BelongsToMany<MeetingAssistant, $this, MeetingSignature, 'signature'> */
    public function assistants(): BelongsToMany
    {
        return $this->belongsToMany(MeetingAssistant::class, 'meeting_signatures')
            ->using(MeetingSignature::class)
            ->as('signature')
            ->withPivot(['id', 'type', 'approved', 'ip_address', 'browser', 'device', 'comment', 'approval_date'])
            ->withTimestamps();
    }

    /** @return HasMany<MeetingEvidence, $this> */
    public function evidences(): HasMany
    {
        return $this->hasMany(MeetingEvidence::class);
    }
}
