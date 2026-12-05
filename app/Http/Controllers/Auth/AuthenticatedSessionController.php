<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Services\CurpValidator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Support\QueryExceptionWithoutBindings;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view (V2 — Vuetify / Material Design 3).
     */
    public function create(): Response
    {
        return Inertia::render('V2/Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
            'canDemoLogin' => (bool) config('demo.enabled'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        // Sin el identificador tecleado (correo, usuario legado o CURP), ni el token CSRF ni el id de sesión: solo qué
        // tipo de identificador llegó y si venían contraseña y token, que es lo que sirve para diagnosticar un 419 o un
        // login fallido (revisión de seguridad 2026-11-23).
        $identifier = (string) $request->input('email');
        $identifierKind = match (true) {
            $identifier === '' => 'vacio',
            filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false => 'correo',
            CurpValidator::hasValidStructure(CurpValidator::normalize($identifier)) => 'curp',
            default => 'usuario',
        };
        Log::info('=== LOGIN ATTEMPT ===', [
            'identifier_kind' => $identifierKind,
            'has_password' => ! empty($request->input('password')),
            'has_csrf_token' => filled($request->input('_token')),
            'has_session' => $request->hasSession(),
            'ip' => $request->ip(),
        ]);

        // Custom Login Logic: Allow login by email, legacy username, or CURP.
        // If the 'email' input is NOT a valid email, intentar:
        //   1) legacy_username (médicos migrados de v1, ej. "mlegado")
        //   2) CURP (pacientes)
        // Y resolver al email real para que la autenticación estándar de Laravel funcione.
        try {
            $input = $request->input('email');
            if (! filter_var($input, FILTER_VALIDATE_EMAIL)) {
                // 1) Intento por legacy_username (médicos y staff migrados)
                $userByLegacy = \App\Models\User::query()
                    ->where('legacy_username', $input)
                    ->whereNotNull('email')
                    ->first();

                if ($userByLegacy) {
                    $request->merge(['email' => $userByLegacy->email]);
                    // Sin usuario ni correo en el log, solo el id (revisión de seguridad 2026-11-23).
                    Log::info('Login via legacy_username', ['user_id' => $userByLegacy->id]);
                } else {
                    // 2) Fallback: puede ser CURP de paciente. Un borrador «por confirmar» no identifica a nadie:
                    // no sirve para entrar (dos pacientes pueden compartirlo y no es su CURP).
                    $patient = CurpValidator::isDraft(CurpValidator::normalize((string) $input))
                        ? null
                        : \App\Models\Patient::where('curp', $input)->first();
                    if ($patient && $patient->email) {
                        $request->merge(['email' => $patient->email]);
                        // La CURP y el correo del paciente no van al log (LFPDPPP): solo el id del expediente.
                        Log::info('Login via CURP', ['patient_id' => $patient->id]);
                    }
                }
            }

            $request->authenticate();
            Log::info('Authentication successful');
        } catch (ValidationException $e) {
            // Credenciales equivocadas o demasiados intentos: es el uso normal del login, no una falla de la app. Aviso
            // sin traza (con argumentos visibles, la traza lleva lo tecleado) y sin el identificador (seguimiento de la
            // revisión de seguridad 2026-11-25).
            Log::warning('Authentication failed', [
                'identifier_kind' => $identifierKind,
                'reason' => ($e->errors()['email'][0] ?? null) === trans('auth.failed') ? 'credenciales' : 'bloqueo',
                'ip' => $request->ip(),
            ]);
            throw $e;
        } catch (QueryException $e) {
            // Base caída o consulta rota: sigue como error, pero el mensaje de una QueryException pega en el SQL lo
            // tecleado (correo, usuario legado o CURP) y el manejador de excepciones lo registraba tal cual. Se relanza
            // una copia con el error del driver, la conexión y el SQL, sin los valores (seguimiento 2 de la revisión de
            // seguridad, 2026-11-25).
            Log::error('Authentication failed', [
                'exception' => $e::class,
                'identifier_kind' => $identifierKind,
                'ip' => $request->ip(),
            ]);
            throw QueryExceptionWithoutBindings::from($e);
        } catch (\Exception $e) {
            // Falla real (base caída, hash ilegible...): sigue como error. El mensaje y la traza los registra el manejador
            // de excepciones al relanzarla; aquí no se repiten porque el mensaje de una QueryException trae lo tecleado.
            Log::error('Authentication failed', [
                'exception' => $e::class,
                'identifier_kind' => $identifierKind,
                'ip' => $request->ip(),
            ]);
            throw $e;
        }

        $request->session()->regenerate();
        Log::info('Session regenerated, redirecting to dashboard');

        return redirect()->intended(route('v2.dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Sin el id de sesión ni los tokens CSRF (con ellos se suplanta la sesión mientras viva): solo si llegó token por
        // cabecera o por formulario, que es lo que sirve para diagnosticar un 419 (seguimiento de la revisión de
        // seguridad 2026-11-25).
        Log::info('=== LOGOUT ATTEMPT ===', [
            'user_id' => Auth::id(),
            'ip' => $request->ip(),
            'has_csrf_header' => filled($request->header('X-CSRF-TOKEN')),
            'has_csrf_input' => filled($request->input('_token')),
        ]);

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        Log::info('Logout successful, session invalidated');

        return redirect('/v2/login');
    }
}
