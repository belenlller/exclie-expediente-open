<?php

/*
|--------------------------------------------------------------------------
| «Mi copia» del médico: copia completa y cifrada del expediente (28-nov-2026)
|--------------------------------------------------------------------------
| Incluido al final de routes/web.php. El rol filtra la puerta; quién se lleva qué lo decide ExportScope (médico:
| sus pacientes; administrador: su establecimiento) y solo quien pidió una copia la descarga o la borra.
*/

use App\Http\Controllers\Privacy\FullRecordExportController;
use App\Http\Middleware\EnsureFullRecordExportEnabled;
use Illuminate\Support\Facades\Route;

// Con el interruptor apagado (copia-completa.enabled) todas responden 404.
Route::middleware(['auth', EnsureFullRecordExportEnabled::class, 'role:Médico|Medico|Administrador|Super Admin'])->prefix('v2/mi-copia')->name('v2.copia-completa.')->group(function () {
    Route::get('/', [FullRecordExportController::class, 'index'])->name('index');
    // demo.restricted: la cuenta de demostración no arma copias (como las demás acciones que no se deshacen solas).
    Route::post('/', [FullRecordExportController::class, 'store'])->middleware(['demo.restricted', 'throttle:6,60,mi-copia-completa'])->name('store');
    Route::get('/{uuid}/descargar', [FullRecordExportController::class, 'download'])->whereUuid('uuid')->name('download');
    Route::delete('/{uuid}', [FullRecordExportController::class, 'destroy'])->whereUuid('uuid')->middleware(['demo.restricted', 'throttle:30,1,mi-copia-borrar'])->name('destroy');
});
