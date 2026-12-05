<?php

use App\Http\Controllers\Signing\SignedDocumentController;
use Illuminate\Support\Facades\Route;

/*
| Documentos firmados con e.firma distintos de la receta (Cumplimiento 2026: orden de estudios, informe, referencia,
| constancia, nota de consulta, informe radiológico e informe de bioseñales). Todo detrás del gate del programa
| (FormRequest) y de la visibilidad del paciente (controller).
*/
Route::middleware(['auth', 'verified'])->prefix('documentos')->group(function () {
    Route::middleware('throttle:30,1,firmar-documento')->group(function () {
        Route::post('/consultas/{consultation}/orden', [SignedDocumentController::class, 'studyOrder'])->name('issued-documents.study-order');
        Route::post('/consultas/{consultation}/nota', [SignedDocumentController::class, 'consultationNote'])->name('issued-documents.consultation-note');
        Route::post('/consultas/{consultation}/{type}', [SignedDocumentController::class, 'narrative'])
            ->whereIn('type', array_keys(\App\Domain\Signing\Services\DocumentTypes::NARRATIVE_SLUGS))->name('issued-documents.narrative');
        Route::post('/pacientes/{patient}/radiologia/{report}', [SignedDocumentController::class, 'radiology'])->name('issued-documents.radiology');
        Route::post('/pacientes/{patient}/biosenales/{biosignal}', [SignedDocumentController::class, 'biosignal'])->name('issued-documents.biosignal');
    });
    Route::get('/fuente/{kind}/{id}', [SignedDocumentController::class, 'bySource'])
        ->whereIn('kind', ['consulta', 'radiologia', 'biosenales'])->whereNumber('id')->name('issued-documents.by-source');
});
