<?php

namespace App\Models;

use App\Enums\ServiceRequestDocumentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_request_id', 'kind', 'position', 'disk', 'path', 'original_name', 'uploaded_by'])]
class ServiceRequestDocument extends Model
{
    protected function casts(): array
    {
        return [
            'kind' => ServiceRequestDocumentKind::class,
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
