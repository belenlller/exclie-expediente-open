<?php

declare(strict_types=1);

namespace App\Http\Controllers\Demo;

use App\Domain\Demo\Soluciones\CatalogoDeSoluciones;
use App\Domain\Demo\Soluciones\TarjetasDelIndice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Demo\SolucionDeMuestraRequest;
use Illuminate\Http\Response;

/** Soluciones de ejemplo de la edición de Japón: públicas, sin guardar nada. Con la marca apagada, 404 (EnsureInstalacionDemoJapon). */
class SolucionesDeMuestraController extends Controller
{
    public function indice(CatalogoDeSoluciones $catalogo, TarjetasDelIndice $tarjetas, string $idioma = 'ja'): Response
    {
        return response()->view('demo-japon.soluciones.indice', ['idioma' => $idioma, 'pestanas' => $catalogo->pestanas($idioma), 'clave' => null, 'activa' => null, 'tarjetas' => $tarjetas->para($idioma), 'entrada' => []]);
    }

    public function ver(SolucionDeMuestraRequest $request, CatalogoDeSoluciones $catalogo, string $solucion, string $idioma = 'ja'): Response
    {
        $muestra = $request->solucion();
        $entrada = $request->entrada();

        return response()->view($muestra->vista(), [
            'idioma' => $idioma, 'pestanas' => $catalogo->pestanas($idioma), 'clave' => $solucion, 'activa' => $catalogo->pestanaDe($solucion),
            'entrada' => $entrada, 'rechazada' => $request->rechazada(), 'datos' => $muestra->datos($entrada, $idioma),
        ], $request->rechazada() ? 422 : 200);
    }
}
