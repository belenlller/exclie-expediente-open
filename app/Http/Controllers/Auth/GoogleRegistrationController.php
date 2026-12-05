<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\LinkGoogleAccountAction;
use App\Domain\Identity\Actions\RegisterUserAction;
use App\Domain\Identity\DTOs\RegisterUserDTO;
use App\Domain\Identity\Services\PostLoginRedirector;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CompleteGoogleRegistrationRequest;
use App\Http\Requests\Auth\LinkGoogleAccountRequest;
use App\Models\User;
use App\Notifications\LinkGoogleAccountNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Pantallas intermedias del login con Google (ver GoogleAuthController):
 * - "¿Cómo usarás Exclie?" para correos nuevos (H-005).
 * - "Vincular tu cuenta de Google" para correos que ya tienen cuenta (H-006).
 */
class GoogleRegistrationController extends Controller
{
    /** Minutos de validez del enlace de vinculación enviado por correo. */
    private const LINK_TTL_MINUTES = 30;

    public function __construct(private readonly PostLoginRedirector $redirector) {}

    public function showRegister(Request $request): Response|RedirectResponse
    {
        $pending = $this->pending($request, 'register');
        if (! $pending) {
            return $this->expired();
        }

        return Inertia::render('V2/Auth/GoogleRegister', [
            'google' => ['name' => $pending['name'], 'email' => $pending['email'], 'avatar' => $pending['avatar']],
            'perfil' => $request->session()->get('google_register_profile'),
        ]);
    }

    public function storeRegister(CompleteGoogleRegistrationRequest $request, RegisterUserAction $register): RedirectResponse
    {
        $pending = $this->pending($request, 'register');
        if (! $pending) {
            return $this->expired();
        }

        // Carrera: alguien registró ese correo mientras tanto → vincular, no duplicar.
        if (User::withTrashed()->whereRaw('LOWER(email) = ?', [$pending['email']])->exists()) {
            return redirect()->route('login')->with('error', 'Ya existe una cuenta con ese correo. Entra con Google de nuevo para vincularla.');
        }

        $user = $register->execute(RegisterUserDTO::fromGooglePending($request, $pending));

        $request->session()->forget([GoogleAuthController::PENDING_SESSION_KEY, 'google_register_profile']);
        Auth::login($user, true);
        $request->session()->regenerate();

        return $this->redirector->redirect($user);
    }

    public function showLink(Request $request): Response|RedirectResponse
    {
        $pending = $this->pending($request, 'link');
        if (! $pending) {
            return $this->expired();
        }

        return Inertia::render('V2/Auth/GoogleLink', [
            'google' => ['name' => $pending['name'], 'email' => $pending['email'], 'avatar' => $pending['avatar']],
            'status' => session('status'),
        ]);
    }

    public function storeLink(LinkGoogleAccountRequest $request, LinkGoogleAccountAction $link): RedirectResponse
    {
        $pending = $this->pending($request, 'link');
        if (! $pending) {
            return $this->expired();
        }

        $user = User::find($pending['user_id']);

        if (! $user || ! Hash::check((string) $request->input('password'), (string) $user->password)) {
            Log::warning('Vincular Google: contraseña incorrecta', ['user_id' => $pending['user_id'], 'ip' => $request->ip()]);

            throw ValidationException::withMessages([
                'password' => 'La contraseña no coincide. Si no la recuerdas, pide el enlace por correo.',
            ]);
        }

        return $this->linkAndLogin($request, $link, $user, $pending);
    }

    /** Envía al correo de la cuenta un enlace firmado para vincular sin contraseña. */
    public function sendLinkEmail(Request $request): RedirectResponse
    {
        $pending = $this->pending($request, 'link');
        if (! $pending) {
            return $this->expired();
        }

        $user = User::find($pending['user_id']);
        if ($user) {
            $token = Str::random(48);
            Cache::put('google_link:'.$token, [
                'user_id' => $user->id,
                'google_id' => $pending['google_id'],
                'email' => $pending['email'],
                'avatar' => $pending['avatar'],
            ], now()->addMinutes(self::LINK_TTL_MINUTES));

            $url = URL::temporarySignedRoute('auth.google.link.confirm', now()->addMinutes(self::LINK_TTL_MINUTES), ['token' => $token]);
            $user->notify(new LinkGoogleAccountNotification($url, self::LINK_TTL_MINUTES));
        }

        return back()->with('status', 'Te enviamos un enlace a '.$pending['email'].'. Ábrelo para terminar de vincular tu cuenta.');
    }

    /** Destino del enlace firmado del correo (puede abrirse en otro dispositivo). */
    public function confirmLinkFromEmail(Request $request, string $token, LinkGoogleAccountAction $link): RedirectResponse
    {
        $data = Cache::pull('google_link:'.$token);
        if (! $data) {
            return redirect()->route('login')->with('error', 'El enlace ya se usó o caducó. Vuelve a entrar con Google.');
        }

        $user = User::find($data['user_id']);
        if (! $user || ! $user->is_active) {
            return redirect()->route('login')->with('error', 'La cuenta ya no está disponible.');
        }

        if (Auth::check() && Auth::id() !== $user->id) {
            Auth::logout();
        }

        return $this->linkAndLogin($request, $link, $user, $data);
    }

    private function linkAndLogin(Request $request, LinkGoogleAccountAction $link, User $user, array $google): RedirectResponse
    {
        try {
            $link->execute($user, [
                'google_id' => $google['google_id'],
                'email' => $google['email'],
                'avatar' => $google['avatar'] ?? null,
            ]);
        } catch (\RuntimeException $e) {
            return redirect()->route('login')->with('error', $e->getMessage());
        }

        $request->session()->forget(GoogleAuthController::PENDING_SESSION_KEY);
        Auth::login($user, true);
        $request->session()->regenerate();

        return $this->redirector->redirect($user)->with('success', 'Tu cuenta de Google quedó vinculada. La próxima vez entra directo con Google.');
    }

    /** @return array<string, mixed>|null */
    private function pending(Request $request, string $mode): ?array
    {
        $pending = $request->session()->get(GoogleAuthController::PENDING_SESSION_KEY);

        if (! is_array($pending) || ($pending['mode'] ?? null) !== $mode) {
            return null;
        }

        if (($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(GoogleAuthController::PENDING_SESSION_KEY);

            return null;
        }

        return $pending;
    }

    private function expired(): RedirectResponse
    {
        return redirect()->route('login')->with('error', 'Tu sesión con Google expiró. Vuelve a intentarlo.');
    }
}
