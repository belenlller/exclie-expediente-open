<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Auth de la APP MÓVIL del paciente (specs/01-auth de ExclieMovil).
 *
 * Mismos usuarios del portal; tokens Sanctum por dispositivo. SOLO rol
 * Paciente — cuentas clínicas no entran a la app. Bitácora de login/logout
 * (trazabilidad NOM-004). Mensajes de error genéricos (no filtrar si el
 * correo existe).
 */
class PatientAuthController extends Controller
{
    public const TOKEN_DAYS = 60;

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'required|string|max:100',
        ]);

        $user = \App\Models\User::where('email', $validated['email'])->first();

        // Bitácora de accesos (user_login_logs): los mismos eventos que el login web, registrados por
        // LogUserAuthActivity; una fila por intento, el correo tal como se tecleó y nunca la contraseña.
        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            event(new \Illuminate\Auth\Events\Failed('sanctum', $user, ['email' => $validated['email']]));

            return response()->json(['message' => 'Credenciales incorrectas.'], 401);
        }

        if (! $user->hasRole('Paciente')) {
            event(new \Illuminate\Auth\Events\Failed('sanctum', $user, ['email' => $validated['email']]));

            return response()->json(['message' => 'Esta app es exclusiva para pacientes.'], 403);
        }

        if (! ($user->is_active ?? true)) {
            event(new \Illuminate\Auth\Events\Failed('sanctum', $user, ['email' => $validated['email']]));

            return response()->json(['message' => 'Tu cuenta está desactivada. Contacta a tu clínica.'], 403);
        }

        // P1-4 (2026-11-02): los tokens de la app ya no son eternos; vencen a los 60 días y la app pide volver a entrar.
        $token = $user->createToken($validated['device_name'], ['*'], now()->addDays(self::TOKEN_DAYS))->plainTextToken;

        Log::info('AppMovil: login', [
            'user_id' => $user->id,
            'device' => $validated['device_name'],
            'ip' => $request->ip(),
        ]);
        event(new \Illuminate\Auth\Events\Login('sanctum', $user, false));

        // SGSI A.8.12 (2026-11-12): el cuerpo trae la credencial. SecurityHeaders solo pone
        // no-store si hay usuario autenticado y aquí aún no lo hay (se entra por credenciales,
        // no por sesión ni token), así que el login lo declara él mismo.
        return response()->json([
            'token' => $token,
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'preferred_language' => $user->preferred_language ?? 'es'],
            'must_change_password' => $user->password_changed_at === null,
        ])->header('Cache-Control', 'no-store, no-cache, must-revalidate, private, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);

        return response()->json([
            'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'preferred_language' => $user->preferred_language ?? 'es'],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        // Revoca SOLO el token actual (otros dispositivos siguen).
        $user->currentAccessToken()?->delete();

        Log::info('AppMovil: logout', ['user_id' => $user->id, 'ip' => $request->ip()]);

        return response()->json(['ok' => true]);
    }

    /**
     * Datos de la pantalla Inicio: próxima cita + contadores.
     */
    public function home(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasRole('Paciente'), 403);

        $patient = $user->primaryPatientRecord();
        abort_if($patient === null, 404, 'Tu cuenta aún no está ligada a un expediente.');

        $next = \App\Models\Appointment::query()
            ->where('patient_id', $patient->id)
            ->where('start', '>=', now())
            ->whereIn('status', ['scheduled', 'confirmed'])
            ->orderBy('start')
            ->first();

        $pendingQuestionnaires = \App\Models\QuestionnaireInvitation::query()
            ->where('patient_id', $patient->id)
            ->where('status', 'pending')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();

        return response()->json([
            'next_appointment' => $next?->start?->locale('es')->isoFormat('D MMM YYYY · H:mm'),
            'pending_questionnaires' => $pendingQuestionnaires,
            'patient' => [
                'id' => $patient->id,
                'first_name' => $patient->first_name,
            ],
        ]);
    }
}
