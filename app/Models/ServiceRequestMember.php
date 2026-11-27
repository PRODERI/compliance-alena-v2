<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Miembro adicional (representante, accionista…). El rol se guarda tal cual lo escribió v1. */
#[Fillable(['service_request_id', 'repeater_key', 'position', 'type_document', 'identification_number', 'name', 'role'])]
class ServiceRequestMember extends Model
{
    /** @return BelongsTo<ServiceRequest, $this> */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }
}
