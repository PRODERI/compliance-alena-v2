<?php

// Las pantallas viven en el panel de Filament (app/Providers/Filament/AppPanelProvider.php).
// Aquí solo van las rutas públicas firmadas (firma de actas, documentos enviados por correo).

use App\Http\Controllers\ConceptController;
use App\Http\Controllers\DocumentController;
use Illuminate\Support\Facades\Route;

Route::get('/documentos/{document}', DocumentController::class)
    ->middleware(['auth', 'signed'])
    ->name('documents.show');

Route::get('/concepto/{serviceRequest}', ConceptController::class)
    ->middleware(['auth', 'signed'])
    ->name('concepts.show');
