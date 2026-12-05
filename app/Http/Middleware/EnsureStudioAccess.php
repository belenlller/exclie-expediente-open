<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe acceso a Exclie Studio Builder a la whitelist definida en
 * config('services.exclie_studio.access_whitelist'). Si la whitelist está
 * vacía → cualquier rol Médico/Super Admin entra (uso normal). Si tiene
 * emails → SOLO esos emails entran, sin importar el rol.
 *
 * Diseñado para fase pre-launch privado: solo admin@tucorreo.com mientras
 * iteramos el agente conversacional.
 */
class EnsureStudioAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $whitelist = collect(config('services.exclie_studio.access_whitelist', []))
            ->filter()
            ->map(fn ($email) => mb_strtolower(trim((string) $email)));

        if ($whitelist->isEmpty()) {
            return $next($request);
        }

        $user = Auth::user();
        $email = $user ? mb_strtolower((string) $user->email) : null;

        if (! $email || ! $whitelist->contains($email)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Exclie Studio está en acceso privado durante la fase de pruebas.',
                ], 403);
            }

            abort(403, 'Exclie Studio está en acceso privado durante la fase de pruebas.');
        }

        return $next($request);
    }
}
