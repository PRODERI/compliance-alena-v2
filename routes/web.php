<?php

// Las pantallas viven en el panel de Filament (app/Providers/Filament/AppPanelProvider.php).
// Aquí solo van las rutas públicas firmadas (firma de actas, documentos enviados por correo).

use App\Http\Controllers\ConceptController;
use App\Http\Controllers\ConceptVerificationController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\LegacyLinkController;
use App\Http\Controllers\MeetingSignatureController;
use App\Http\Controllers\SupportController;
use Illuminate\Support\Facades\Route;

Route::get('/documentos/{document}', DocumentController::class)
    ->middleware(['auth', 'signed', 'throttle:downloads'])
    ->name('documents.show');

Route::get('/concepto/{serviceRequest}', ConceptController::class)
    ->middleware(['auth', 'signed', 'throttle:downloads'])
    ->name('concepts.show');

// Verificación pública de conceptos: el QR del PDF lleva a /verificar/{código}.
Route::middleware('throttle:concept-verify')->group(function () {
    Route::get('/verificar', [ConceptVerificationController::class, 'form'])->name('concepts.verify');
    Route::get('/verificar/{code}', [ConceptVerificationController::class, 'show'])->name('concepts.verify.show');
});

// Firma pública de actas desde el correo. Misma ruta que v1: los enlaces ya enviados siguen sirviendo.
Route::get('/metting-documents/signature/process/{token}', [MeetingSignatureController::class, 'show'])
    ->middleware('throttle:meeting-signature-view')
    ->name('meetings.signature');
Route::post('/metting-documents/signature/process/{token}', [MeetingSignatureController::class, 'store'])
    ->middleware('throttle:meeting-signature-submit')
    ->name('meetings.signature.store');
Route::get('/metting-documents/signature/process/{token}/pdf', [MeetingSignatureController::class, 'pdf'])
    ->middleware('throttle:meeting-signature-view')
    ->name('meetings.signature.pdf');

// Enlaces de v1 en correos ya enviados (§5.4): con sesión, redirigen a los enlaces firmados nuevos (que
// además revisan el permiso). Vencen con COMPLIANCE_LEGACY_LINKS_UNTIL.
Route::get('/operations/service-request/send-comments/{base64}', [LegacyLinkController::class, 'gone']);
Route::middleware(['auth', 'throttle:downloads'])->group(function () {
    Route::get('/operaciones/service-request/documents/concepts/{base64}', [LegacyLinkController::class, 'concept']);
    Route::get('/operaciones/service-request/documents/{base64}', [LegacyLinkController::class, 'result']);
    Route::get('/operaciones/service-request/download-concept/{base64}', [LegacyLinkController::class, 'conceptPdf']);
    Route::get('/documents/formats/{base64}', [LegacyLinkController::class, 'file']);
    Route::get('/documents/supplers/{base64}', [LegacyLinkController::class, 'file']);
});

// Soporte: adjuntos y enlaces de correos ya enviados (v1: /soporte/{id} y /soporte/admin/ticket/{id}).
Route::middleware(['auth', 'throttle:downloads'])->prefix('soporte')->group(function () {
    Route::get('/adjuntos/{attachment}', [SupportController::class, 'attachment'])->whereNumber('attachment')->name('support.attachments.download');
    Route::get('/admin/ticket/{ticket}', [SupportController::class, 'team'])->whereNumber('ticket')->name('support.admin.show');
    Route::get('/{ticket}', [SupportController::class, 'client'])->whereNumber('ticket')->name('support.client.show');
});
