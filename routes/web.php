<?php

// Las pantallas viven en el panel de Filament (app/Providers/Filament/AppPanelProvider.php).
// Aquí solo van las rutas públicas firmadas (firma de actas, documentos enviados por correo).

use App\Http\Controllers\ConceptController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\MeetingSignatureController;
use App\Http\Controllers\SupportController;
use Illuminate\Support\Facades\Route;

Route::get('/documentos/{document}', DocumentController::class)
    ->middleware(['auth', 'signed', 'throttle:downloads'])
    ->name('documents.show');

Route::get('/concepto/{serviceRequest}', ConceptController::class)
    ->middleware(['auth', 'signed', 'throttle:downloads'])
    ->name('concepts.show');

// Firma pública de actas desde el correo. Misma ruta que v1: los enlaces ya enviados siguen sirviendo.
Route::get('/metting-documents/signature/process/{token}', [MeetingSignatureController::class, 'show'])
    ->middleware('throttle:meeting-signature-view')
    ->name('meetings.signature');
Route::post('/metting-documents/signature/process/{token}', [MeetingSignatureController::class, 'store'])
    ->middleware('throttle:meeting-signature-submit')
    ->name('meetings.signature.store');

// Soporte: adjuntos y enlaces de correos ya enviados (v1: /soporte/{id} y /soporte/admin/ticket/{id}).
Route::middleware(['auth', 'throttle:downloads'])->prefix('soporte')->group(function () {
    Route::get('/adjuntos/{attachment}', [SupportController::class, 'attachment'])->whereNumber('attachment')->name('support.attachments.download');
    Route::get('/admin/ticket/{ticket}', [SupportController::class, 'team'])->whereNumber('ticket')->name('support.admin.show');
    Route::get('/{ticket}', [SupportController::class, 'client'])->whereNumber('ticket')->name('support.client.show');
});
