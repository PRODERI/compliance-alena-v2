<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['meeting_document_id', 'disk', 'path', 'original_name', 'uploaded_by'])]
class MeetingEvidence extends Model
{
    protected $table = 'meeting_evidences';

    /** @return BelongsTo<MeetingDocument, $this> */
    public function meetingDocument(): BelongsTo
    {
        return $this->belongsTo(MeetingDocument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
