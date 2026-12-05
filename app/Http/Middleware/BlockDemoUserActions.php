<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloquea a la cuenta demo las acciones que romperían el ciclo diario:
 * cambio de password/perfil, invitaciones y compra de créditos.
 * Todo lo clínico (pacientes, consultas, agenda, IA) queda libre —
 * la limpieza real es el reset de las 8:00 am.
 *
 * Alias: demo.restricted
 */
class BlockDemoUserActions
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! isDemoUser($request->user())) {
            return $next($request);
        }

        $message = config('demo.restricted_message');

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], 403);
        }

        return back()->with('error', $message);
    }
}
