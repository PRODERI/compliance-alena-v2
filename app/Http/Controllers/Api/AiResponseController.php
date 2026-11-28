<?php

namespace App\Http\Controllers\Api;

use App\Actions\ServiceRequests\AiResponses;
use App\Models\ServiceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Recibe la respuesta del agente IA. Mismo contrato que v1: ruta, cabecera X-Webhook-Token (hash_equals)
 * y cuerpo JSON. La ruta se conserva porque Alena Diligence la tiene configurada.
 */
class AiResponseController
{
    public function __invoke(Request $request, string $code, AiResponses $responses): JsonResponse
    {
        $token = (string) config('services.alena_diligence.token');

        if ($token === '' || ! hash_equals($token, (string) $request->header('X-Webhook-Token'))) {
            Log::warning('Webhook de IA con token inválido.', ['ip' => $request->ip(), 'code' => $code]);

            return response()->json(['message' => 'No autorizado.'], 401);
        }

        $data = $request->validate([
            'code' => ['required', 'string'],
            'no_vixor' => ['nullable'],
            'type_service' => ['nullable', 'string'],
            'company' => ['nullable', 'array'],
            'concepto_final' => ['required', 'string', Rule::in(AiResponses::codes())],
            'requiere_revision_humana' => ['nullable', 'boolean'],
            'resumen' => ['nullable', 'string'],
            'conclusion' => ['nullable', 'string'],
            'sujetos' => ['nullable', 'array'],
            'archivos' => ['nullable', 'array'],
            'fecha' => ['nullable', 'string'],
        ]);

        $serviceRequest = ServiceRequest::query()->where('code', $code)->first();

        if (! $serviceRequest || $data['code'] !== $code) {
            return response()->json(['message' => 'Solicitud no encontrada.'], 404);
        }

        $responses->receive($serviceRequest, $data);

        Log::info('Respuesta de IA recibida para la solicitud.', ['code' => $code]);

        return response()->json(['message' => 'Respuesta recibida correctamente.']);
    }
}
