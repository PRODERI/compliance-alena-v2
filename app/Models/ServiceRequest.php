<?php

namespace App\Models;

use App\Enums\AiResponseStatus;
use App\Enums\DocumentType;
use App\Enums\Permission;
use App\Enums\PersonType;
use App\Enums\RoleName;
use App\Enums\ServiceRequestResult;
use App\Enums\ServiceRequestStatus;
use App\Enums\ServiceType;
use Database\Factories\ServiceRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable([
    'user_id', 'user_operador_id', 'code', 'type_service', 'name_of_the_evaluated', 'identification_number',
    'type_document', 'person_type', 'counterparty', 'workstation', 'phone_1', 'phone_2', 'address', 'city',
    'customer_comment', 'operador_comment', 'operador_to_customer_comment', 'observacion',
    'ai_response', 'ai_response_status', 'result', 'is_pep', 'status',
    'intensified_at', 'intensified_reason', 'ddi_requested_docs', 'ddi_docs_uploaded_at', 'date_end_service',
    'contact_person_name', 'contact_person_position', 'contact_person_email', 'num_consult',
])]
class ServiceRequest extends Model
{
    /** @use HasFactory<ServiceRequestFactory> */
    use HasFactory, HasUuids, LogsActivity, SoftDeletes;

    /** Nombre del log del historial de solicitudes (mismo que v1). */
    public const ACTIVITY_LOG = 'solicitudes';

    /** Mismos valores por defecto que la tabla, para que el historial no registre cambios fantasma. */
    protected $attributes = [
        'status' => 'Pendiente',
        'result' => 'Sin Definir',
    ];

    protected function casts(): array
    {
        return [
            'type_service' => ServiceType::class,
            'type_document' => DocumentType::class,
            'person_type' => PersonType::class,
            'status' => ServiceRequestStatus::class,
            'result' => ServiceRequestResult::class,
            'ai_response_status' => AiResponseStatus::class,
            'ai_response' => 'array',
            'is_pep' => 'boolean',
            'intensified_at' => 'datetime',
            'ddi_docs_uploaded_at' => 'datetime',
            'date_end_service' => 'datetime',
        ];
    }

    /**
     * Historial del ciclo de vida (funciÃ³n de historial de v1). No registra datos personales
     * del evaluado ni la respuesta completa de la IA.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(self::ACTIVITY_LOG)
            ->logOnly([
                'code',
                'type_service',
                'status',
                'result',
                'user_operador_id',
                'ai_response_status',
                'intensified_at',
                'intensified_reason',
                'ddi_docs_uploaded_at',
                'date_end_service',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Solicitudes que el usuario puede ver: Root y operadores todas; el Oficial las de sus empresas
     * asignadas; el Admin las de su empresa; quien crea solicitudes, las propias.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->hasRoleName(RoleName::Root)) {
            return;
        }

        if ($user->hasRoleName(RoleName::ComplianceOfficer)) {
            $query->whereHas('user', fn (Builder $users) => $users->whereIn(
                'company_id',
                $user->assignedCompanies()->select('companies.id'),
            ));

            return;
        }

        if ($user->hasPermissionTo(Permission::OperatorService->value)) {
            return;
        }

        if ($user->hasRoleName(RoleName::Admin)) {
            $query->whereHas('user', fn (Builder $users) => $users->where('company_id', $user->company_id));

            return;
        }

        if ($user->hasPermissionTo(Permission::ServiceRequests->value)) {
            $query->where('user_id', $user->id);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_operador_id');
    }

    /** @return HasMany<ServiceRequestDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(ServiceRequestDocument::class)->orderBy('kind')->orderBy('position');
    }

    /** @return HasMany<ServiceRequestMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(ServiceRequestMember::class)->orderBy('position');
    }

    /** @return HasMany<DocumentRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(DocumentRead::class);
    }
}
