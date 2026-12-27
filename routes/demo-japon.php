<?php

use App\Domain\Demo\Services\SitioDemoJapon;
use App\Http\Controllers\Demo\SolucionesDeMuestraController;
use App\Http\Middleware\EnsureInstalacionDemoJapon;
use Illuminate\Support\Facades\Route;

/*
| Soluciones de ejemplo de la edición de Japón (config/demo_japon.php): páginas públicas con pestañas (CatalogoDeSoluciones).
| Sin sesión, sin guardar nada y sin llamar afuera. Sin la marca, 404.
*/
Route::middleware([EnsureInstalacionDemoJapon::class, 'throttle:demo-japon-consulta'])->prefix('demo-soluciones')->name('demo-japon.')->group(function () {
    Route::get('{idioma?}', [SolucionesDeMuestraController::class, 'indice'])->whereIn('idioma', SitioDemoJapon::IDIOMAS)->name('soluciones');
    Route::get('{solucion}/{idioma?}', [SolucionesDeMuestraController::class, 'ver'])->where('solucion', '[a-z][a-z-]{2,40}')->whereIn('idioma', SitioDemoJapon::IDIOMAS)->name('solucion');
});
