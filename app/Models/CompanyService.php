<?php

namespace App\Models;

use App\Enums\ServiceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Servicio contratado por la empresa y su tarifa (JSON companies.services de v1). */
#[Fillable(['company_id', 'service_type', 'price'])]
class CompanyService extends Model
{
    protected function casts(): array
    {
        return [
            'service_type' => ServiceType::class,
            'price' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
