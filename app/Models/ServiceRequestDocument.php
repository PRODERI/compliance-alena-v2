<?php

namespace App\Models;

use App\Enums\ServiceRequestDocumentKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['service_request_id', 'kind', 'position', 'source_key', 'source_shape', 'disk', 'path', 'original_name', 'uploaded_by'])]
class ServiceRequestDocument extends Model
{
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /** Archivo del propio flujo (informe, concepto, DDI) o null si es un documento del catálogo document_kinds. */
    public function systemKind(): ?ServiceRequestDocumentKind
    {
        return ServiceRequestDocumentKind::tryFrom($this->kind);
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
