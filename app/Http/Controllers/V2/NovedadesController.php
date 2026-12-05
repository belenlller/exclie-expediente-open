<?php

namespace App\Http\Controllers\V2;

use App\Domain\Identity\Services\NovedadesService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class NovedadesController extends Controller
{
    public function marcarVista(Request $request, string $clave, NovedadesService $novedades): Response
    {
        $novedades->marcarVista($request->user(), $clave);

        return response()->noContent();
    }
}
