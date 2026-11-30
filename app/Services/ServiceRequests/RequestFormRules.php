<?php

namespace App\Services\ServiceRequests;

use App\Enums\Catalog;
use App\Enums\DocumentRequirement;
use App\Enums\ServiceRequestStatus;
use App\Models\CatalogItem;
use App\Models\CounterpartyType;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Reglas del formulario de solicitud, todas desde configuración (v1: CompaniesService::pluckService y
 * CounterpartyTypeService, con reglas fijas para Cliente/Cliente DDI y Vixor que aquí son datos).
 */
class RequestFormRules
{
    /**
     * Solicitud que impide crear otra de la misma persona (mismo tipo y número de documento) en la empresa
     * del usuario, o del propio usuario si no tiene empresa: una pendiente, en curso o rechazada se corrige
     * o se espera en lugar de duplicarla.
     */
    public function openDuplicate(User $owner, ?string $typeDocument, ?string $number, ?string $exceptId = null): ?ServiceRequest
    {
        if (blank($typeDocument) || blank($number)) {
            return null;
        }

        return ServiceRequest::query()
            ->where('type_document', $typeDocument)
            ->where('identification_number', trim($number))
            ->whereIn('status', array_filter(ServiceRequestStatus::cases(), fn (ServiceRequestStatus $status) => $status->blocksNewRequest()))
            ->when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->when(
                $owner->company_id,
                fn (Builder $query) => $query->whereHas('user', fn (Builder $user) => $user->where('company_id', $owner->company_id)),
                fn (Builder $query) => $query->where('user_id', $owner->id),
            )
            ->latest()
            ->first();
    }

    /** Mensaje para quien intenta duplicar: corregir la rechazada o esperar la que está en curso. */
    public function duplicateMessage(ServiceRequest $existing): string
    {
        return __($existing->status === ServiceRequestStatus::Rejected ? 'ui.correction.duplicate_rejected' : 'ui.correction.duplicate_open', [
            'code' => $existing->code,
            'status' => mb_strtolower($existing->status->getLabel()),
        ]);
    }

    /**
     * Tipos de servicio que el usuario puede pedir: los contratados por su empresa (company_services);
     * si la empresa no tiene ninguno registrado (p. ej. la empresa propia del Oficial), todos los activos.
     *
     * @return array<string, string>
     */
    public function serviceTypeOptions(User $user): array
    {
        $active = CatalogItem::options(Catalog::ServiceTypes);
        $contracted = $user->company?->services()->pluck('service_type')->all() ?? [];

        return $contracted === [] ? $active : array_intersect_key($active, array_flip($contracted));
    }

    /**
     * Contrapartes activas para el tipo de servicio, limitadas a las asignadas al usuario si tiene.
     *
     * @return array<string, string>
     */
    public function counterpartyOptions(User $user, ?string $serviceType): array
    {
        $assigned = $user->counterparties()->pluck('counterparty')->all();

        return $this->activeCounterparties()
            ->filter(fn (CounterpartyType $type) => $type->service_types === null || in_array($serviceType, $type->service_types, true))
            ->filter(fn (CounterpartyType $type) => $assigned === [] || in_array($type->name, $assigned, true))
            ->pluck('label', 'name')
            ->all();
    }

    public function counterpartyRequiresDetail(?string $counterparty): bool
    {
        return (bool) $this->activeCounterparties()->firstWhere('name', $counterparty)?->requires_detail;
    }

    /** El tipo de contraparte pide el representante legal para este tipo de persona (p. ej. Cliente, jurídica). */
    public function requiresLegalRepresentative(?string $counterparty, ?string $personType): bool
    {
        $personTypes = $this->activeCounterparties()->firstWhere('name', $counterparty)?->legal_representative_person_types;

        return filled($personType) && in_array($personType, $personTypes ?? [], true);
    }

    /**
     * Qué hace el formulario con un documento. Primero las reglas del catálogo de documentos por tipo de
     * servicio (settings.service_types y settings.requirement); después la configuración del tipo de
     * contraparte para el tipo de persona.
     */
    public function documentRequirement(?string $counterparty, ?string $personType, CatalogItem $document, ?string $serviceType): DocumentRequirement
    {
        $serviceTypes = $document->setting('service_types');

        if (is_array($serviceTypes)) {
            if (! in_array($serviceType, $serviceTypes, true)) {
                return DocumentRequirement::Hidden;
            }

            $forced = DocumentRequirement::tryFrom((string) $document->setting('requirement'));

            if ($forced) {
                return $forced;
            }
        }

        if (! $counterparty || ! $personType) {
            return DocumentRequirement::Hidden;
        }

        $config = $this->activeCounterparties()->firstWhere('name', $counterparty)?->document_config;

        return DocumentRequirement::tryFrom($config[$personType][$document->value] ?? '') ?? DocumentRequirement::Hidden;
    }

    /** @return Collection<int, CounterpartyType> */
    private function activeCounterparties(): Collection
    {
        return once(fn () => CounterpartyType::query()->where('is_active', true)->orderBy('sort_order')->get());
    }
}
