<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Tipo de contraparte con la configuración de documentos (App\Enums\DocumentRequirement) por tipo de persona.
 *
 * @property array<string, array<string, string>> $document_config
 * @property list<string>|null $service_types
 * @property list<string>|null $legal_representative_person_types
 */
#[Fillable(['name', 'label', 'is_active', 'sort_order', 'document_config', 'service_types', 'requires_detail', 'legal_representative_person_types'])]
class CounterpartyType extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'document_config' => 'array',
            'service_types' => 'array',
            'requires_detail' => 'boolean',
            'legal_representative_person_types' => 'array',
        ];
    }
}
