<?php

namespace App\Http\Middleware;

use App\Models\Patient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePatientAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $patient = $request->route('patient');

        if (! $patient instanceof Patient) {
            $patientId = $request->route('patient');
            if ($patientId) {
                $patient = Patient::find($patientId);
            }
        }

        if (! $patient) {
            return $next($request);
        }

        $user = $request->user();

        // Super Admin y Administrador siempre tienen acceso
        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return $next($request);
        }

        // Validar acceso via doctor_patient (incluye check de expiración)
        if (! $patient->isAccessibleBy($user)) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Ya no tienes acceso a este paciente.',
                ], 403);
            }

            $redirectRoute = str_starts_with($request->route()?->getName() ?? '', 'v2.')
                ? 'v2.patients.index'
                : 'clinical.patients.index';

            return redirect()->route($redirectRoute)
                ->with('error', 'Ya no tienes acceso a este paciente.');
        }

        return $next($request);
    }
}
