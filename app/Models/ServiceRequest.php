<?php

namespace App\Models;

use App\Enums\AiResponseStatus;
use App\Enums\Catalog;
use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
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
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property ServiceRequestStatus $status
 * @property AiResponseStatus|null $ai_response_status
 * @property array<string, mixed>|null $ai_response
 * @property bool|null $is_pep
 * @property Carbon|null $intensified_at
 * @property Carbon|null $ddi_docs_uploaded_at
 * @property int $ddi_reminders_sent
 * @property Carbon|null $ddi_last_reminder_at
 * @property Carbon|null $rejected_at
 * @property int $rejection_reminders_sent
 * @property Carbon|null $rejection_last_reminder_at
 * @property Carbon|null $date_end_service
 */
#[Fillable([
    'user_id', 'user_operador_id', 'code', 'type_service', 'name_of_the_evaluated', 'identification_number',
    'type_document', 'person_type', 'counterparty', 'counterparty_detail', 'legal_representative_name', 'legal_representative_identification', 'workstation', 'phone_1', 'phone_2', 'address', 'city',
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

    /** Mismo valor por defecto que la tabla, para que el historial no registre cambios fantasma. */
    protected $attributes = [
        'status' => 'Pendiente',
    ];

    /** type_service, result, type_document y person_type son valores de catálogos editables (App\Enums\Catalog). */
    protected static function booted(): void
    {
        static::creating(function (self $request) {
            $request->result ??= CatalogItem::defaultValue(Catalog::Results);
        });
    }

    protected function casts(): array
    {
        return [
            'status' => ServiceRequestStatus::class,
            'ai_response_status' => AiResponseStatus::class,
            'ai_response' => 'array',
            'is_pep' => 'boolean',
            'intensified_at' => 'datetime',
            'ddi_docs_uploaded_at' => 'datetime',
            'ddi_reminders_sent' => 'integer',
            'ddi_last_reminder_at' => 'datetime',
            'rejected_at' => 'datetime',
            'rejection_reminders_sent' => 'integer',
            'rejection_last_reminder_at' => 'datetime',
            'date_end_service' => 'datetime',
        ];
    }

    /**
     * Historial del ciclo de vida (función de historial de v1). No registra datos personales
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
                'operador_to_customer_comment',
                'ai_response_status',
                'intensified_at',
                'intensified_reason',
                'ddi_docs_uploaded_at',
                'ddi_last_reminder_at',
                'rejection_last_reminder_at',
                'date_end_service',
            ])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * Solicitudes que el usuario puede ver, según los permisos de alcance que tenga su rol (configurables):
     * todas, las de sus empresas asignadas, las de su empresa o, con service.requests, las propias.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        self::constrainToVisible($query, $user);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function constrainToVisible(Builder $query, User $user): Builder
    {
        self::applyVisibility($query, $user, everything: true);

        return $query;
    }

    /**
     * "Mis solicitudes", como en v1: las de sus empresas asignadas (Oficial), las de su empresa (Admin de cliente)
     * o las propias. Ver todas (service.scope.all) sirve para operar, reportes e historial, no para esta lista.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function constrainToRequester(Builder $query, User $user): Builder
    {
        self::applyVisibility($query, $user, everything: false);

        return $query;
    }

    /** @param  Builder<covariant Model>  $query */
    private static function applyVisibility(Builder $query, User $user, bool $everything): void
    {
        if ($everything && $user->hasAnyPermission([Permission::Root->value, Permission::ScopeAllRequests->value])) {
            return;
        }

        if ($user->checkPermissionTo(Permission::ScopeAssignedCompanies->value)) {
            $query->whereHas('user', fn (Builder $users) => $users->whereIn(
                'company_id',
                $user->assignedCompanies()->select('companies.id'),
            ));

            return;
        }

        if ($user->checkPermissionTo(Permission::ScopeCompanyRequests->value)) {
            $query->whereHas('user', fn (Builder $users) => $users->where('company_id', $user->company_id));

            // Como en v1: si tiene contrapartes asignadas, solo ve las solicitudes de esas contrapartes.
            $counterparties = $user->counterparties()->pluck('counterparty')->all();
            if ($counterparties !== []) {
                $query->whereIn('counterparty', $counterparties);
            }

            return;
        }

        if (! $everything || $user->checkPermissionTo(Permission::ServiceRequests->value)) {
            $query->where('user_id', $user->id);

            return;
        }

        $query->whereRaw('1 = 0');
    }

    /** Fecha de emisión del concepto: el cierre de la solicitud realizada. Sin concepto, null. */
    public function conceptIssuedAt(): ?Carbon
    {
        return $this->status === ServiceRequestStatus::Done ? $this->date_end_service : null;
    }

    /** El concepto vale config('compliance.requests.validity_months') meses desde su emisión. */
    public function conceptExpiresAt(): ?Carbon
    {
        return $this->conceptIssuedAt()?->copy()->addMonthsNoOverflow((int) config('compliance.requests.validity_months'));
    }

    /** @return HasMany<ConceptVerification, $this> */
    public function conceptVerifications(): HasMany
    {
        return $this->hasMany(ConceptVerification::class);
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
