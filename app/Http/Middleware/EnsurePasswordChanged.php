<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si un paciente nunca ha cambiado su password (assignAccount le generó una
 * temporal), forzar redirect a /password/first-change.
 *
 * Solo aplica a rol Paciente. Otros roles no se ven afectados.
 * Rutas exentas: la propia página de cambio, logout, password reset.
 */
class EnsurePasswordChanged
{
    private const EXEMPT_ROUTE_NAMES = [
        'password.first-change',
        'password.first-change.update',
        'password.update',
        'password.email',
        'password.request',
        'password.reset',
        'password.confirm',
        'password.store',
        'logout',
        'verification.notice',
        'verification.send',
        'verification.verify',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user) {
            return $next($request);
        }

        // Solo aplica para pacientes; staff clínico tiene flujos manuales de password.
        if (! method_exists($user, 'hasRole') || ! $user->hasRole('Paciente')) {
            return $next($request);
        }

        // Si ya cambió el password al menos una vez, no hacer nada.
        if ($user->password_changed_at !== null) {
            return $next($request);
        }

        $current = $request->route()?->getName();
        if ($current && in_array($current, self::EXEMPT_ROUTE_NAMES, true)) {
            return $next($request);
        }

        return redirect()->route('password.first-change');
    }
}
