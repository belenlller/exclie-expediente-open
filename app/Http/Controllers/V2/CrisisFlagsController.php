<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Models\PsychCrisisFlag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Banderas de crisis del Acompañante — la vista del MÉDICO.
 *
 * Muestra SOLO el hecho (paciente, nivel, fecha, origen chat/cuestionario);
 * el CONTENIDO de la plática jamás aparece aquí (consentimiento firmado:
 * "tu médico únicamente recibiría un aviso — nunca el contenido").
 * El médico ve banderas de SUS pacientes; admin ve todas. Atenderla queda
 * registrado (acknowledged_by + at) — trazabilidad del deber de cuidado.
 */
class CrisisFlagsController extends Controller
{
    public function index(Request $request): Response
    {
        $user = Auth::user();
        abort_if($user->hasRole('Paciente'), 403);

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Administrador']) || (bool) ($user->is_admin ?? false);

        $flags = PsychCrisisFlag::query()
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name')
            ->when(! $isAdmin, function ($q) use ($user) {
                // Médico: solo banderas de pacientes a los que tiene acceso.
                $q->whereHas('patient.doctors', fn ($dq) => $dq->where('users.id', $user->id));
            })
            ->when($request->boolean('pendientes'), fn ($q) => $q->whereNull('acknowledged_at'))
            ->orderByRaw('acknowledged_at IS NOT NULL') // pendientes primero
            ->orderByDesc('detected_at')
            ->limit(200)
            ->get()
            ->map(fn ($f) => [
                'id' => $f->id,
                'patient_id' => $f->patient_id,
                'patient_name' => trim(($f->patient->first_name ?? '').' '.($f->patient->paternal_last_name ?? '').' '.($f->patient->maternal_last_name ?? '')),
                'level' => $f->level,
                'origin' => str_starts_with((string) $f->conversation_id, 'questionnaire:') ? 'cuestionario' : 'chat',
                'detected_at' => $f->detected_at?->toIso8601String(),
                'acknowledged_at' => $f->acknowledged_at?->toIso8601String(),
            ]);

        return Inertia::render('V2/Clinical/CrisisFlags', ['flags' => $flags]);
    }

    public function acknowledge(Request $request, PsychCrisisFlag $flag)
    {
        $user = Auth::user();
        abort_if($user->hasRole('Paciente'), 403);

        $isAdmin = $user->hasAnyRole(['Super Admin', 'Administrador']) || (bool) ($user->is_admin ?? false);
        if (! $isAdmin) {
            $patient = $flag->patient()->first();
            abort_unless($patient && method_exists($user, 'hasAccessToPatient') && $user->hasAccessToPatient($patient), 403);
        }

        if (! $flag->acknowledged_at) {
            $flag->update(['acknowledged_at' => now(), 'acknowledged_by_user_id' => $user->id]);
            Log::info('CrisisFlags: bandera atendida', [
                'flag_id' => $flag->id, 'patient_id' => $flag->patient_id, 'by_user_id' => $user->id,
            ]);
        }

        return back();
    }
}
