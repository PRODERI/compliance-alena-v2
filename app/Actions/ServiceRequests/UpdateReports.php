<?php

namespace App\Actions\ServiceRequests;

use App\Enums\ServiceRequestDocumentKind;
use App\Enums\ServiceRequestStatus;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Corregir los informes, el número de consulta o las observaciones de una solicitud finalizada (v1: "Subir Informe"). */
class UpdateReports extends Operation
{
    /** @param  array{report_files?: list<string>, num_consult?: string|null, observacion?: string|null}  $data */
    public function handle(User $operator, ServiceRequest $request, array $data): ServiceRequest
    {
        if ($request->status !== ServiceRequestStatus::Done) {
            throw ValidationException::withMessages(['status' => 'Solo se corrigen informes de solicitudes realizadas.']);
        }

        DB::transaction(function () use ($operator, $request, $data) {
            $request->update(array_filter([
                'num_consult' => $data['num_consult'] ?? null,
                'observacion' => $data['observacion'] ?? null,
            ], fn ($value) => $value !== null));

            $this->storeDocuments($operator, $request, ServiceRequestDocumentKind::ResultReport, $data['report_files'] ?? []);
        });

        return $request;
    }
}
