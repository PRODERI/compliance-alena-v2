<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Tipo de contraparte con la configuración de documentos (hidden|optional|required) por Natural/Juridica. */
#[Fillable(['name', 'label', 'is_active', 'sort_order', 'document_config'])]
class CounterpartyType extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'document_config' => 'array',
        ];
    }
}
