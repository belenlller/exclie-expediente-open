<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rol para la IA clínica (ClinicalAiAccess, revisión de acceso a la IA del 2026-11-28), alias «ia.rol».
 *
 *   ia.rol:clinica → gate ia-clinica (Médico, Enfermería o Super Admin)
 *   ia.rol:medico  → gate ia-medico (solo Médico)
 *
 * Va en la lista de prioridad antes de SubstituteBindings (bootstrap/app.php): quien no tiene el rol recibe 403 sin
 * que se resuelva el paciente o la consulta de la URL, así que la respuesta no cambia si el id existe, es de otro
 * establecimiento o no existe. Con `can:` el binding corría primero y un id ajeno daba 403 y uno inexistente 404.
 */
final class EnsureClinicalAiRole
{
    public function handle(Request $request, Closure $next, string $nivel = 'clinica'): Response
    {
        $user = $request->user();
        if (! $user) {
            throw new AuthenticationException;
        }

        $decision = Gate::forUser($user)->inspect($nivel === 'medico' ? 'ia-medico' : 'ia-clinica');
        if ($decision->denied()) {
            return response()->json(['message' => $decision->message()], 403);
        }

        return $next($request);
    }
}
