<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Demo\Services\SitioDemoJapon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las rutas de demostración de la edición de Japón solo existen con la marca encendida (config/demo_japon.php): en cualquier
 * otra instalación responden 404, haya sesión o no.
 */
class EnsureInstalacionDemoJapon
{
    public function __construct(private readonly SitioDemoJapon $sitio) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->sitio->activo(), 404);

        return $next($request);
    }
}
