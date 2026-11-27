<?php

namespace App\Actions\ServiceRequests;

use App\Enums\Catalog;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Mail\ServiceRequests\ResultIssued;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Cerrar con resultado (v1: "Gestionar" → Realizado). Los resultados que el operador puede elegir son los
 * del catálogo marcados con settings.operator_selectable. El informe va como archivos o como enlace; el
 * Oficial puede cargar su propio concepto en PDF. Ya no se marca nada contable (D3).
 */
class CloseWithResult extends Operation
{
    /**
     * Datos: result, is_pep, contact_person_name, contact_person_position, contact_person_email, observacion,
     * comment, num_consult, report_files (rutas) o report_url, custom_concept (ruta, opcional).
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $operator, ServiceRequest $request, array $data): ServiceRequest
    {
        $this->ensureTransition($request, ServiceRequestStatus::Done);

        $data = Validator::make($data, [
            'result' => ['required', Rule::in(self::selectableResults())],
            'is_pep' => ['required', 'boolean'],
            'contact_person_name' => ['nullable', 'string', 'max:255'],
            'contact_person_position' => ['nullable', 'string', 'max:255'],
            'contact_person_email' => ['nullable', 'email', 'max:255'],
            'observacion' => ['nullable', 'string', 'max:10000'],
            'comment' => ['nullable', 'string', 'max:10000'],
            'num_consult' => ['nullable', 'string', 'max:255'],
            'report_files' => ['required_without:report_url', 'nullable', 'array'],
            'report_files.*' => ['string'],
            'report_url' => ['required_without:report_files', 'nullable', 'url:http,https', 'max:2048'],
            'custom_concept' => ['nullable', 'string'],
        ], [], ['report_files' => 'informes', 'report_url' => 'enlace del informe'])->validate();

        DB::transaction(function () use ($operator, $request, $data) {
            $request->update([
                'status' => ServiceRequestStatus::Done,
                'result' => $data['result'],
                'is_pep' => (bool) $data['is_pep'],
                'contact_person_name' => $data['contact_person_name'] ?? null,
                'contact_person_position' => $data['contact_person_position'] ?? null,
                'contact_person_email' => $data['contact_person_email'] ?? null,
                'observacion' => $data['observacion'] ?? null,
                'operador_to_customer_comment' => $data['comment'] ?? null,
                'num_consult' => $data['num_consult'] ?? null,
                'date_end_service' => now(),
            ]);

            filled($data['report_url'] ?? null)
                ? $this->storeDocuments($operator, $request, ServiceRequestDocumentKind::ResultReport, [$data['report_url']], asUrl: true)
                : $this->storeDocuments($operator, $request, ServiceRequestDocumentKind::ResultReport, array_values($data['report_files'] ?? []));

            if (filled($data['custom_concept'] ?? null)) {
                $this->storeDocuments($operator, $request, ServiceRequestDocumentKind::CustomConcept, [$data['custom_concept']]);
            }
        });

        Mail::to($request->user)->queue(new ResultIssued($request));

        return $request;
    }

    /** @return list<string> */
    public static function selectableResults(): array
    {
        return CatalogItem::active(Catalog::Results)
            ->filter(fn (CatalogItem $item) => (bool) $item->setting('operator_selectable'))
            ->pluck('value')->values()->all();
    }
}
