<?php

namespace App\Models;

use Database\Factories\ClientDataViewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vista de base de datos que expone a un cliente sus solicitudes con el contrato de v1 (D10, P12).
 *
 * @property int $id
 * @property string $view_name
 * @property string $company_id
 * @property bool $is_active
 * @property string|null $notes
 */
#[Fillable(['view_name', 'company_id', 'is_active', 'notes'])]
class ClientDataView extends Model
{
    /** @use HasFactory<ClientDataViewFactory> */
    use HasFactory;

    /** Nombre válido para una vista: evita inyección SQL al crearla (no admite parámetros enlazados). */
    public const NAME_PATTERN = '/^view_[a-z0-9_]{1,59}$/';

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
