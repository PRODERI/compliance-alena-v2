<?php

namespace App\Actions\ServiceRequests;

use App\Enums\Catalog;
use App\Enums\DocumentRequirement;
use App\Enums\Permission;
use App\Enums\ServiceRequestStatus;
use App\Jobs\SendServiceRequestWebhook;
use App\Mail\ServiceRequests\CorrectedByClient;
use App\Mail\ServiceRequests\Created;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Services\DocumentStorage;
use App\Services\ServiceRequests\RequestFormRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Crea una solicitud o la corrige mientras está Pendiente o Rechazada (v1: Create/EditServiceRequestLivewire).
 * Al crear: código único, aviso por correo y webhook a Alena Diligence. Al corregir una Rechazada vuelve a
 * Pendiente, o a En proceso con su operador si quedó a nombre de quien la rechazó (y se le avisa por correo);
 * sin webhook. Todas las reglas salen de la configuración (RequestFormRules)
 * y se validan aquí también, aunque se salte el formulario.
 */
class SaveServiceRequest
{
    public function __construct(private RequestFormRules $rules, private DocumentStorage $storage) {}

    /**
     * Datos del formulario: type_service, type_document, identification_number, name_of_the_evaluated,
     * person_type, counterparty, counterparty_detail, legal_representative_name, legal_representative_identification, workstation, phone_1, phone_2, address, city,
     * customer_comment, members (lista de type_document, identification_number, name, role) y documents
     * ({clave del catálogo document_kinds: ruta ya guardada en el disco de documentos}).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data, ?ServiceRequest $request = null): ServiceRequest
    {
        if ($request === null && ! $actor->checkPermissionTo(Permission::ServiceRequests->value)) {
            throw new AuthorizationException('No puede crear solicitudes.');
        }

        if ($request !== null && ! in_array($request->status, [ServiceRequestStatus::Pending, ServiceRequestStatus::Rejected], true)) {
            throw ValidationException::withMessages(['status' => 'Solo se corrigen solicitudes pendientes o rechazadas.']);
        }

        $owner = $request->user ?? $actor;
        $data = $this->validate($owner, $data, $request);

        if ($existing = $this->rules->openDuplicate($owner, $data['type_document'], $data['identification_number'], $request?->id)) {
            throw ValidationException::withMessages(['identification_number' => $this->rules->duplicateMessage($existing)]);
        }

        $isNew = $request === null;
        $corrected = $request?->status === ServiceRequestStatus::Rejected;

        $request = DB::transaction(function () use ($actor, $owner, $data, $request) {
            $request ??= new ServiceRequest([
                'user_id' => $owner->id,
                'code' => $this->newCode(),
                'status' => ServiceRequestStatus::Pending,
            ]);

            // Corregida: vuelve al operador que la rechazó; las rechazadas sin operador (de v1) quedan Pendientes.
            if ($request->status === ServiceRequestStatus::Rejected) {
                $request->status = $request->user_operador_id ? ServiceRequestStatus::InProcess : ServiceRequestStatus::Pending;
            }

            $request->fill([
                ...array_intersect_key($data, array_flip([
                    'type_service', 'type_document', 'identification_number', 'person_type', 'counterparty',
                    'phone_1', 'phone_2', 'address', 'city', 'customer_comment',
                ])),
                'name_of_the_evaluated' => mb_strtoupper(trim($data['name_of_the_evaluated'])),
                'workstation' => filled($data['workstation'] ?? null) ? mb_strtoupper(trim($data['workstation'])) : null,
                'counterparty_detail' => $this->rules->counterpartyRequiresDetail($data['counterparty']) ? ($data['counterparty_detail'] ?? null) : null,
                ...$this->legalRepresentative($data),
            ])->save();

            // Solo se reemplaza el tipo de documento en el que se subió un archivo nuevo; los demás se conservan.
            foreach ($data['documents'] ?? [] as $kind => $path) {
                if (blank($path) || $request->documents()->where('kind', $kind)->where('path', $path)->exists()) {
                    continue;
                }

                $request->documents()->where('kind', $kind)->delete();
                $request->documents()->create([
                    'kind' => $kind,
                    'source_key' => (string) Str::uuid(),
                    'source_shape' => 'object',
                    'disk' => $this->storage->disk(),
                    'path' => $path,
                    'original_name' => basename($path),
                    'uploaded_by' => $actor->id,
                ]);
            }

            $request->members()->delete();
            foreach (array_values($data['members'] ?? []) as $position => $member) {
                $request->members()->create([
                    'repeater_key' => (string) Str::uuid(),
                    'position' => $position,
                    'type_document' => $member['type_document'] ?? null,
                    'identification_number' => $member['identification_number'] ?? null,
                    'name' => filled($member['name'] ?? null) ? mb_strtoupper(trim($member['name'])) : null,
                    'role' => $member['role'] ?? null,
                ]);
            }

            return $request;
        });

        if ($isNew) {
            $this->notify($request);
        }

        if ($corrected) {
            activity(ServiceRequest::ACTIVITY_LOG)->performedOn($request)->causedBy($actor)->event('corrected')->log('Corrección');

            if ($request->operator?->email) {
                Mail::to($request->operator)->queue(new CorrectedByClient($request));
                activity(ServiceRequest::ACTIVITY_LOG)->performedOn($request)->causedBy($actor)->event('operator_notified')->log('Aviso al operador');
            }
        }

        return $request->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validate(User $owner, array $data, ?ServiceRequest $request): array
    {
        $documentType = CatalogItem::item(Catalog::DocumentTypes, $data['type_document'] ?? null);
        $identification = ['required', 'string'];

        if ($documentType?->setting('numeric')) {
            $identification[] = 'regex:/^[0-9]+$/';
        }
        if ($min = $documentType?->setting('min_length')) {
            $identification[] = "min:{$min}";
        }
        if ($max = $documentType?->setting('max_length')) {
            $identification[] = "max:{$max}";
        }

        $legalRepresentative = $this->rules->requiresLegalRepresentative($data['counterparty'] ?? null, $data['person_type'] ?? null);

        $rules = [
            'type_service' => ['required', Rule::in(array_keys($this->rules->serviceTypeOptions($owner)))],
            'type_document' => ['required', Rule::in(CatalogItem::values(Catalog::DocumentTypes))],
            'identification_number' => $identification,
            'name_of_the_evaluated' => ['required', 'string', 'max:255'],
            'person_type' => ['required', Rule::in(CatalogItem::values(Catalog::PersonTypes))],
            'counterparty' => ['required', Rule::in(array_keys($this->rules->counterpartyOptions($owner, $data['type_service'] ?? null)))],
            'counterparty_detail' => [Rule::requiredIf(fn () => $this->rules->counterpartyRequiresDetail($data['counterparty'] ?? null)), 'nullable', 'string', 'max:100'],
            'legal_representative_name' => [Rule::requiredIf($legalRepresentative), 'nullable', 'string', 'max:255'],
            'legal_representative_identification' => [Rule::requiredIf($legalRepresentative), 'nullable', 'string', 'max:50'],
            'workstation' => ['nullable', 'string', 'max:100'],
            'phone_1' => ['nullable', 'string', 'max:50'],
            'phone_2' => ['nullable', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:255'],
            'customer_comment' => ['nullable', 'string', 'max:5000'],
            'members' => ['nullable', 'array'],
            'members.*.type_document' => ['nullable', Rule::in(CatalogItem::values(Catalog::DocumentTypes))],
            'members.*.identification_number' => ['nullable', 'string', 'max:50'],
            'members.*.name' => ['nullable', 'string', 'max:255'],
            'members.*.role' => ['nullable', Rule::in(CatalogItem::values(Catalog::MemberRoles))],
            'documents' => ['nullable', 'array'],
        ];

        foreach (CatalogItem::active(Catalog::DocumentKinds) as $document) {
            $requirement = $this->rules->documentRequirement($data['counterparty'] ?? null, $data['person_type'] ?? null, $document, $data['type_service'] ?? null);
            $alreadyUploaded = $request?->documents()->where('kind', $document->value)->exists() ?? false;

            $rules["documents.{$document->value}"] = match ($requirement) {
                DocumentRequirement::Required => $alreadyUploaded ? ['nullable', 'string'] : ['required', 'string'],
                DocumentRequirement::Optional => ['nullable', 'string'],
                DocumentRequirement::Hidden => ['prohibited'],
            };
        }

        $labels = ['documents' => 'documentos'] + CatalogItem::active(Catalog::DocumentKinds)
            ->mapWithKeys(fn (CatalogItem $item) => ["documents.{$item->value}" => $item->label])->all();

        return Validator::make($data, $rules, [], $labels)->validate();
    }

    private function newCode(): string
    {
        do {
            $code = uniqid((string) config('compliance.requests.code_prefix'));
        } while (ServiceRequest::withTrashed()->where('code', $code)->exists());

        return $code;
    }

    private function notify(ServiceRequest $request): void
    {
        $recipients = User::permission(Permission::NotifyNewRequests->value)->where('is_active', true)->pluck('email')->all();

        if ($recipients !== []) {
            Mail::to(array_shift($recipients))->cc($recipients)->queue(new Created($request));
        }

        SendServiceRequestWebhook::dispatch($request);
    }

    /**
     * Representante legal: solo si la contraparte lo pide para el tipo de persona; si no, se borra.
     *
     * @param  array<string, mixed>  $data
     * @return array{legal_representative_name: string|null, legal_representative_identification: string|null}
     */
    private function legalRepresentative(array $data): array
    {
        if (! $this->rules->requiresLegalRepresentative($data['counterparty'] ?? null, $data['person_type'] ?? null)) {
            return ['legal_representative_name' => null, 'legal_representative_identification' => null];
        }

        return [
            'legal_representative_name' => mb_strtoupper(trim((string) $data['legal_representative_name'])),
            'legal_representative_identification' => trim((string) $data['legal_representative_identification']),
        ];
    }
}
