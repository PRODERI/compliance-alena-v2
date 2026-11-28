<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Código de verificación de un concepto emitido.
 *
 * @property string $code
 * @property string $result
 * @property Carbon $issued_at
 * @property Carbon|null $replaced_at
 */
#[Fillable(['code', 'result', 'issued_at', 'replaced_at'])]
class ConceptVerification extends Model
{
    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'replaced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function serviceRequest(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class);
    }
}
