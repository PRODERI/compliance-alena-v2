<?php

namespace App\Actions\ServiceRequests;

use App\Enums\AiResponseStatus;
use App\Enums\Catalog;
use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Mail\ServiceRequests\ResultIssued;
use App\Models\CatalogItem;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Respuesta del agente IA de Alena Diligence (v1: api\ServiceRequestController::aiResponse y
 * ServiceRequestModel::approveAiResponse). Llega por webhook, queda Pendiente y el operador la aprueba
 * (cierra la solicitud con ese resultado) o la rechaza (la solicitud no cambia). El código de la IA
 * (FAVORABLE, DESFAVORABLE, REVISION) se traduce con settings.ai_code del catálogo de resultados.
 */
class AiResponses extends Operation
{
    /** @return list<string> códigos que la IA puede enviar */
    public static function codes(): array
    {
        return CatalogItem::active(Catalog::Results)
            ->map(fn (CatalogItem $item) => $item->setting('ai_code'))
            ->filter()->values()->all();
    }

    /** @param  array<string, mixed>  $payload  validado por el controlador */
    public function receive(ServiceRequest $request, array $payload): void
    {
        $request->update([
            'ai_response' => $payload,
            'ai_response_status' => AiResponseStatus::Pending,
        ]);
    }

    /**
     * El operador completa PEP, contacto y observaciones (por defecto, resumen y conclusión de la IA).
     *
     * @param  array{is_pep: bool, contact_person_name?: string|null, contact_person_position?: string|null, contact_person_email?: string|null, observacion?: string|null}  $data
     */
    public function approve(User $operator, ServiceRequest $request, array $data): ServiceRequest
    {
        $this->ensurePending($request);
        $this->ensureTransition($request, ServiceRequestStatus::Done);

        $response = $request->ai_response ?? [];
        $files = collect((array) data_get($response, 'archivos', []))
            ->map(fn ($file) => is_array($file) ? ($file['url'] ?? $file['link'] ?? null) : $file)
            ->filter(fn ($url) => is_string($url) && filter_var($url, FILTER_VALIDATE_URL))
            ->values()->all();

        DB::transaction(function () use ($operator, $request, $data, $response, $files) {
            $request->update([
                'status' => ServiceRequestStatus::Done,
                'result' => self::resultFor((string) data_get($response, 'concepto_final')),
                'is_pep' => $data['is_pep'],
                'contact_person_name' => $data['contact_person_name'] ?? null,
                'contact_person_position' => $data['contact_person_position'] ?? null,
                'contact_person_email' => $data['contact_person_email'] ?? null,
                'observacion' => $data['observacion'] ?? self::defaultObservation($request),
                'num_consult' => data_get($response, 'no_vixor') !== null ? (string) data_get($response, 'no_vixor') : null,
                'date_end_service' => now(),
                'ai_response_status' => AiResponseStatus::Approved,
            ]);

            $this->storeDocuments($operator, $request, ServiceRequestDocumentKind::ResultReport, $files, asUrl: true);
        });

        Mail::to($request->user)->queue(new ResultIssued($request));

        return $request;
    }

    public function reject(ServiceRequest $request): ServiceRequest
    {
        $this->ensurePending($request);
        $request->update(['ai_response_status' => AiResponseStatus::Rejected]);

        return $request;
    }

    public static function resultFor(string $aiCode): string
    {
        return CatalogItem::active(Catalog::Results)->first(fn (CatalogItem $item) => $item->setting('ai_code') === strtoupper($aiCode))->value
            ?? (string) CatalogItem::defaultValue(Catalog::Results);
    }

    public static function defaultObservation(ServiceRequest $request): ?string
    {
        $response = $request->ai_response ?? [];

        return trim(data_get($response, 'resumen', '')."\n\n".data_get($response, 'conclusion', '')) ?: null;
    }

    private function ensurePending(ServiceRequest $request): void
    {
        if ($request->ai_response_status !== AiResponseStatus::Pending) {
            throw ValidationException::withMessages(['ai_response' => 'No hay una respuesta de IA pendiente de revisión.']);
        }
    }
}
