<?php

namespace App\Jobs;

use App\Models\ServiceRequest;
use App\Services\ServiceRequests\LegacyShape;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Avisa a Alena Diligence de una solicitud nueva. Mismo payload que v1 (contrato fijado con un test). */
class SendServiceRequestWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60, 300];

    public function __construct(public ServiceRequest $serviceRequest) {}

    public function handle(LegacyShape $shape): void
    {
        $url = config('services.alena_diligence.webhook_url');

        if (blank($url)) {
            Log::info('SendServiceRequestWebhook: WEBHOOK_ALENA_DILIGENCE no configurada, se omite el envío.', [
                'service_request_code' => $this->serviceRequest->code,
            ]);

            return;
        }

        Http::timeout(10)->acceptJson()->post($url, $this->payload($shape))->throw();
    }

    /** @return array<string, mixed> */
    public function payload(LegacyShape $shape): array
    {
        $request = $this->serviceRequest->loadMissing(['user.company', 'documents', 'members']);

        return [
            'code' => $request->code,
            'type_service' => $request->type_service,
            'counterparty' => $request->counterparty,
            'name_of_the_evaluated' => $request->name_of_the_evaluated,
            'identification_number' => $request->identification_number,
            'type_document' => $request->type_document,
            'person_type' => $request->person_type,
            'workstation' => $request->workstation,
            'phone_1' => $request->phone_1,
            'phone_2' => $request->phone_2,
            'address' => $request->address,
            'city' => $request->city,
            'customer_comment' => $request->customer_comment,
            'status' => $request->status->value,
            'formats' => $shape->formats($request),
            'members' => $shape->members($request),
            'created_at' => $request->created_at?->toIso8601String(),
            'company' => [
                'id' => $request->user->company?->id,
                'name' => $request->user->company?->name,
            ],
        ];
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('SendServiceRequestWebhook: falló el envío del webhook.', [
            'service_request_code' => $this->serviceRequest->code,
            'error' => $exception?->getMessage(),
        ]);
    }
}
