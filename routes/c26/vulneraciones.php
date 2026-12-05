<?php

/*
|--------------------------------------------------------------------------
| Cumplimiento 2026: registro de vulneraciones de seguridad (LFPDPPP DOF 20-mar-2025, art. 19)
|--------------------------------------------------------------------------
| Solo Super Admin (rol en la ruta y SecurityIncidentPolicy en cada acción). No hay ruta para borrar. Los avisos se
| generan aquí y los envía una persona. Cada instalación define su procedimiento ante vulneraciones.
*/

use App\Http\Controllers\Privacy\SecurityIncidentController;
use App\Http\Controllers\Privacy\SecurityIncidentNoticeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'role:Super Admin'])->prefix('v2/admin/vulneraciones')->name('c26.incidents.')->group(function () {
    Route::get('/', [SecurityIncidentController::class, 'index'])->name('index');
    Route::post('/', [SecurityIncidentController::class, 'store'])->middleware('throttle:20,1,vulneraciones-alta')->name('store');
    Route::get('/{securityIncident}', [SecurityIncidentController::class, 'show'])->whereUuid('securityIncident')->name('show');
    Route::patch('/{securityIncident}', [SecurityIncidentController::class, 'update'])->whereUuid('securityIncident')->middleware('throttle:60,1,vulneraciones-editar')->name('update');
    Route::post('/{securityIncident}/estado', [SecurityIncidentController::class, 'status'])->whereUuid('securityIncident')->middleware('throttle:60,1,vulneraciones-estado')->name('status');
    Route::post('/{securityIncident}/afectacion', [SecurityIncidentController::class, 'significance'])->whereUuid('securityIncident')->middleware('throttle:60,1,vulneraciones-afectacion')->name('significance');
    Route::post('/{securityIncident}/notas', [SecurityIncidentController::class, 'note'])->whereUuid('securityIncident')->middleware('throttle:60,1,vulneraciones-nota')->name('note');
    Route::post('/{securityIncident}/avisos', [SecurityIncidentNoticeController::class, 'store'])->whereUuid('securityIncident')->middleware('throttle:30,1,vulneraciones-aviso')->name('notices.store');
    Route::post('/{securityIncident}/avisos/{notice}/envio', [SecurityIncidentNoticeController::class, 'delivery'])
        ->whereUuid(['securityIncident', 'notice'])->scopeBindings()->middleware('throttle:30,1,vulneraciones-envio')->name('notices.delivery');
});
