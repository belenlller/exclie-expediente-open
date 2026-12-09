<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureOnboardingIsComplete
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        // El personal con rol propio (Asistente, Enfermería, Administrador...) no pasa por el alta de médico.
        if ($user && ! $user->is_onboarding_complete && ! $user->hasRole('Paciente') && ! $user->skipsDoctorOnboarding()) {
            // Allow access to onboarding routes and logout
            if ($request->routeIs('onboarding.*') || $request->routeIs('v2.onboarding.*') || $request->routeIs('logout')) {
                return $next($request);
            }

            return redirect()->route('v2.onboarding.index');
        }

        // If user is trying to access onboarding but is already complete, redirect to appropriate dashboard
        if ($user && $user->is_onboarding_complete && ($request->routeIs('onboarding.*') || $request->routeIs('v2.onboarding.*'))) {
            $target = $request->routeIs('v2.*') ? 'v2.dashboard' : 'dashboard';
            return redirect()->route($target);
        }

        return $next($request);
    }
}
