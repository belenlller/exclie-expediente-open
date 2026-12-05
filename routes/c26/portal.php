<?php

/*
|--------------------------------------------------------------------------
| Cumplimiento 2026 — Fase 3: portal del paciente y privacidad (LFPDPPP 2025)
|--------------------------------------------------------------------------
| Incluido al final de routes/web.php. Las páginas del paciente solo existen para pacientes cuyo médico titular tiene
| el flag (PatientPortalRollout); con el flag apagado responden 404 y el portal queda como estaba.
*/

use App\Http\Controllers\PatientPortal\Privacy\LegalAcceptanceController;
use App\Http\Controllers\PatientPortal\Privacy\PortalPrivacyController;
use App\Http\Controllers\PatientPortal\Privacy\PortalRecordCopyController;
use App\Http\Controllers\PatientPortal\Privacy\PortalSignedDocumentsController;
use App\Http\Controllers\Privacy\ArcoPanelController;
use App\Http\Controllers\Privacy\PatientAiStatusController;
use Illuminate\Support\Facades\Route;

// Aviso de privacidad simplificado (público, para los puntos de captura).
Route::get('/aviso-de-privacidad-simplificado', fn () => response(view('legal.privacy-simplified'))
    ->header('Cache-Control', 'private, max-age=0, no-cache'))
    ->name('c26.legal.privacy-simplified');

Route::middleware(['auth'])->group(function () {
    // Reaceptación del aviso y las condiciones vigentes (EnsureLegalDocumentsAccepted redirige aquí).
    Route::get('/portal/aviso/aceptar', [LegalAcceptanceController::class, 'show'])->name('c26.legal.accept');
    Route::post('/portal/aviso/aceptar', [LegalAcceptanceController::class, 'store'])->middleware('throttle:20,1,aviso-aceptar')->name('c26.legal.accept.store');
});

Route::middleware(['auth', 'role:Paciente'])->prefix('v2/portal')->name('c26.portal.')->group(function () {
    Route::get('/documentos-firmados', [PortalSignedDocumentsController::class, 'index'])->name('signed-documents');
    Route::get('/documentos-firmados/{uuid}/pdf', [PortalSignedDocumentsController::class, 'pdf'])->whereUuid('uuid')->name('signed-documents.pdf');

    Route::get('/mi-copia', [PortalRecordCopyController::class, 'show'])->name('copy');
    Route::get('/mi-copia/expediente.pdf', [PortalRecordCopyController::class, 'pdf'])->middleware('throttle:10,1,mi-copia-pdf')->name('copy.pdf');
    Route::post('/mi-copia', [PortalRecordCopyController::class, 'store'])->middleware('throttle:10,1,mi-copia-exportar')->name('copy.export');
    Route::get('/mi-copia/{uuid}', [PortalRecordCopyController::class, 'download'])->whereUuid('uuid')->name('copy.download');

    Route::get('/privacidad', [PortalPrivacyController::class, 'show'])->name('privacy');
    Route::post('/privacidad/consentimientos', [PortalPrivacyController::class, 'updateConsent'])->middleware('throttle:30,1,privacidad-consentimientos')->name('privacy.consent');
    Route::post('/privacidad/arco', [PortalPrivacyController::class, 'storeArco'])->middleware('throttle:10,1,privacidad-arco')->name('privacy.arco');
});

Route::middleware(['auth', 'role:Médico|Medico|Super Admin'])->prefix('v2/privacidad')->name('c26.privacy.')->group(function () {
    Route::get('/arco', [ArcoPanelController::class, 'index'])->name('arco.index');
    Route::patch('/arco/{arcoRequest}', [ArcoPanelController::class, 'update'])->middleware('throttle:30,1,arco-atender')->name('arco.update');
    Route::get('/pacientes/{patient}/ia', [PatientAiStatusController::class, 'show'])->whereNumber('patient')->name('patient-ai');
});
