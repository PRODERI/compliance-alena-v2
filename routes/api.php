<?php

use App\Http\Controllers\Api\AiResponseController;
use Illuminate\Support\Facades\Route;

// Respuesta del agente IA de Alena Diligence. Misma ruta que v1 (está configurada en el sistema externo).
Route::post('/operaciones/service-request/ai-response/{code}', AiResponseController::class)
    ->middleware('throttle:ai-webhook')
    ->name('api.ai-response');
