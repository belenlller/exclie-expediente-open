<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Mi copia» tiene interruptor (copia-completa.enabled, COPIA_COMPLETA_ACTIVA). Apagada, sus rutas responden 404: no
 * se confirma que exista. La limpieza programada no pasa por aquí y sigue corriendo.
 */
class EnsureFullRecordExportEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('copia-completa.enabled'), 404);

        return $next($request);
    }
}
