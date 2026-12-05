<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\StoreGoogleCalendarTokensAction;
use App\Domain\Identity\Services\PostLoginRedirector;
use App\Http\Controllers\Controller;
use App\Models\User;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * Google OAuth, separado en dos flujos (2026-10-02):
 *
 * 1. LOGIN / REGISTRO (`/auth/google`): solo `openid email profile`. Nunca pide
 *    Calendar. En el callback:
 *    - google_id conocido → inicia sesión.
 *    - correo ya registrado sin Google ligado → NO entra: pantalla "Vincular"
 *      que exige la contraseña de Exclie o un enlace firmado al correo (H-006).
 *    - correo nuevo → NO crea la cuenta: guarda el perfil de Google en sesión y
 *      pregunta "¿Cómo usarás Exclie?" + aviso de privacidad (H-005).
 *
 * 2. AGENDA (`/auth/google/connect`, solo personal clínico autenticado):
 *    autorización incremental con los scopes de Calendar, access_type=offline.
 *
 * Ambos comparten la misma URL de callback registrada en la consola de Google
 * (no requiere cambios en la consola); el flujo se distingue por la intención
 * guardada en sesión antes de salir a Google.
 */
class GoogleAuthController extends Controller
{
    /** Scopes del login: identidad únicamente. */
    public const LOGIN_SCOPES = ['openid', 'email', 'profile'];

    /** Scopes que solo pide el médico al conectar su agenda. */
    public const CALENDAR_SCOPES = [
        'https://www.googleapis.com/auth/calendar.readonly',
        'https://www.googleapis.com/auth/calendar.events',
    ];

    public const INTENT_SESSION_KEY = 'google_oauth_intent';

    public const PENDING_SESSION_KEY = 'google_pending';

    /** Minutos que vive en sesión el perfil de Google pendiente de completar. */
    public const PENDING_TTL_MINUTES = 15;

    public function __construct(private readonly PostLoginRedirector $redirector) {}

    /**
     * Login / registro con Google: solo identidad.
     */
    public function redirect(Request $request): RedirectResponse
    {
        try {
            $request->session()->put(self::INTENT_SESSION_KEY, 'login');
            $request->session()->forget(self::PENDING_SESSION_KEY);

            // Perfil elegido en /register (si vino de ahí) para preseleccionarlo.
            if (in_array($request->query('perfil'), ['medico', 'paciente'], true)) {
                $request->session()->put('google_register_profile', $request->query('perfil'));
            }

            return Socialite::driver('google')
                ->setScopes(self::LOGIN_SCOPES)
                ->with(['prompt' => 'select_account'])
                ->redirect();
        } catch (Exception $e) {
            Log::error('Error al redirigir a Google OAuth', ['error' => $e->getMessage()]);

            return redirect()
                ->route('login')
                ->with('error', 'No se pudo iniciar el proceso de autenticación con Google. Por favor, intenta de nuevo.');
        }
    }

    /**
     * Conectar Google Calendar (solo médicos/personal clínico ya autenticados).
     * Autorización incremental: conserva los scopes ya concedidos.
     */
    public function connect(Request $request): RedirectResponse
    {
        try {
            /** @var User $user */
            $user = $request->user();

            $request->session()->put(self::INTENT_SESSION_KEY, 'calendar');

            return Socialite::driver('google')
                ->setScopes(array_merge(self::LOGIN_SCOPES, self::CALENDAR_SCOPES))
                ->with(array_filter([
                    'access_type' => 'offline',
                    'prompt' => 'consent',
                    'include_granted_scopes' => 'true',
                    'login_hint' => $user->google_email ?: $user->email,
                ]))
                ->redirect();
        } catch (Exception $e) {
            Log::error('Error al iniciar conexión de Google Calendar', ['error' => $e->getMessage()]);

            return redirect()
                ->back()
                ->with('error', 'No se pudo iniciar la conexión con Google. Por favor, intenta de nuevo.');
        }
    }

    public function callback(Request $request, StoreGoogleCalendarTokensAction $storeCalendar): RedirectResponse
    {
        $intent = $request->session()->pull(self::INTENT_SESSION_KEY, 'login');

        // Usuario autenticado que no viene de "Conectar agenda": nada que hacer.
        if (Auth::check() && $intent !== 'calendar') {
            return redirect()->route('v2.dashboard');
        }

        if ($request->filled('error')) {
            // El usuario canceló en la pantalla de Google.
            return $intent === 'calendar' && Auth::check()
                ? redirect()->route('v2.profile.edit')->with('error', 'No se conectó Google Calendar.')
                : redirect()->route('login')->with('error', 'Se canceló el inicio de sesión con Google.');
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException $e) {
            Log::warning('Google OAuth: state inválido (sesión expirada o CSRF)', ['ip' => $request->ip()]);

            return redirect()->route('login')->with('error', 'La sesión con Google expiró. Intenta de nuevo.');
        } catch (Exception $e) {
            Log::error('Error en callback de Google OAuth', ['error' => $e->getMessage()]);

            return redirect()->route('login')->with('error', 'No se pudo completar la autenticación con Google. Por favor, intenta de nuevo.');
        }

        if ($intent === 'calendar') {
            if (! Auth::check()) {
                return redirect()->route('login')->with('error', 'Inicia sesión antes de conectar tu agenda de Google.');
            }

            try {
                $storeCalendar->execute($request->user(), $googleUser);
            } catch (\RuntimeException $e) {
                return redirect()->route('v2.profile.edit')->with('error', $e->getMessage());
            }

            return redirect()->route('v2.profile.edit')->with('success', 'Google Calendar quedó conectado.');
        }

        return $this->handleLogin($request, $googleUser);
    }

    private function handleLogin(Request $request, $googleUser): RedirectResponse
    {
        $googleId = (string) $googleUser->getId();
        $email = mb_strtolower(trim((string) $googleUser->getEmail()));

        // 1) Cuenta ya ligada a este Google → entra.
        $user = User::where('google_id', $googleId)->first();
        if ($user) {
            if (! $user->is_active) {
                return redirect()->route('login')->with('error', 'Tu cuenta está desactivada. Contacta a soporte.');
            }

            Auth::login($user, true);
            $request->session()->regenerate();

            Log::info('Login con Google', ['user_id' => $user->id]);

            return $this->redirector->redirect($user);
        }

        $raw = (array) ($googleUser->user ?? []);
        $emailVerified = filter_var($raw['email_verified'] ?? $raw['verified_email'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($email === '' || ! $emailVerified) {
            return redirect()->route('login')->with('error', 'Tu correo de Google no está verificado. Entra con correo y contraseña.');
        }

        $pending = [
            'google_id' => $googleId,
            'email' => $email,
            'name' => $googleUser->getName(),
            'avatar' => $googleUser->getAvatar(),
            'email_verified' => true,
            'expires_at' => now()->addMinutes(self::PENDING_TTL_MINUTES)->getTimestamp(),
        ];

        // 2) Correo ya registrado (sin este Google) → pedir prueba de propiedad.
        $existing = User::withTrashed()->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existing) {
            if ($existing->trashed() || ! $existing->is_active) {
                return redirect()->route('login')->with('error', 'La cuenta con este correo está desactivada. Contacta a soporte.');
            }

            $request->session()->put(self::PENDING_SESSION_KEY, $pending + ['mode' => 'link', 'user_id' => $existing->id]);

            return redirect()->route('auth.google.link');
        }

        // 3) Correo nuevo → elegir perfil y aceptar aviso antes de crear nada.
        $request->session()->put(self::PENDING_SESSION_KEY, $pending + ['mode' => 'register']);

        return redirect()->route('auth.google.register');
    }

    public function revoke(): RedirectResponse
    {
        try {
            /** @var User $user */
            $user = Auth::user();

            if ($user->google_token) {
                $response = Http::post('https://oauth2.googleapis.com/revoke', [
                    'token' => $user->google_token,
                ]);

                if (! $response->successful() && $response->status() !== 400) {
                    Log::warning('No se pudo revocar token en Google', [
                        'user_id' => $user->id,
                        'status' => $response->status(),
                    ]);
                }
            }

            // forceFill: estos campos no son mass-assignable (antes el update()
            // los descartaba y la "revocación" no limpiaba nada).
            $user->forceFill([
                'google_id' => null,
                'google_email' => null,
                'google_token' => null,
                'google_refresh_token' => null,
                'google_token_expires_at' => null,
                'google_calendar_enabled' => false,
                'google_granted_scopes' => null,
            ])->save();

            Log::info('Acceso a Google revocado', ['user_id' => $user->id]);

            return redirect()
                ->back()
                ->with('success', 'El acceso a tu cuenta de Google ha sido revocado exitosamente.');
        } catch (Exception $e) {
            Log::error('Error al revocar acceso a Google', ['error' => $e->getMessage()]);

            return redirect()
                ->back()
                ->with('error', 'Ocurrió un error al revocar el acceso a Google. Por favor, intenta de nuevo.');
        }
    }
}
