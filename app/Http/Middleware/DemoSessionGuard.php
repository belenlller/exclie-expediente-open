<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\DemoSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guardarraíles del sandbox demo:
 *  1. Expira la sesión al pasar el TTL (cierra y manda al login con aviso).
 *  2. Bloquea todo lo que SALE al mundo real o cobra (WhatsApp, correos,
 *     Stripe, Google, impersonate) aunque el resto del sistema sí funcione.
 *  3. Comparte el estado de la demo para el banner y el switch de vista.
 *
 * Se registra en el grupo 'web' y sale rápido cuando no hay sesión demo.
 */
class DemoSessionGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $demo = $this->resolveSession($request);

        if (! $demo) {
            return $next($request);
        }

        // 1. TTL vencido: fuera, con mensaje amable.
        if ($demo->isExpired()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with(
                'status',
                'Tu sesión de demostración terminó y sus datos se borraron. Puedes iniciar otra cuando quieras.'
            );
        }

        // 2. Acciones prohibidas (solo las que escriben o salen al exterior).
        if ($this->isBlocked($request)) {
            Log::info('Demo: acción bloqueada', [
                'demo_session_id' => $demo->id,
                'route' => $request->route()?->getName(),
            ]);

            $message = 'Esta acción está desactivada en la demostración porque saldría al mundo real (mensajes, correos o cobros). Todo lo demás sí funciona: crea consultas, recetas y usa la IA.';

            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'demo_blocked' => true, 'message' => $message], 403);
            }

            return back()->with('error', $message);
        }

        // 3. Estado para el banner / switch de vista.
        $request->attributes->set('demo_session', $demo);

        \Inertia\Inertia::share([
            'demo' => [
                'active' => true,
                'role' => $demo->role,
                'minutes_left' => $demo->minutesLeft(),
                'expires_at' => $demo->expires_at->toIso8601String(),
                'patient_id' => $demo->patient_id,
            ],
        ]);

        return $next($request);
    }

    private function resolveSession(Request $request): ?DemoSession
    {
        if (! Auth::hasUser() && ! Auth::check()) {
            return null;
        }

        $id = $request->session()->get('demo_session_id');
        if ($id) {
            $demo = DemoSession::find($id);
            if ($demo && (int) $demo->user_id === (int) Auth::id()) {
                return $demo;
            }
        }

        // Fallback: sesión de navegador nueva pero usuario demo (p. ej. tras
        // regenerar cookies). Se ancla por user_id, no por cookie.
        return DemoSession::where('user_id', Auth::id())->whereNull('cleaned_at')->latest('id')->first();
    }

    private function isBlocked(Request $request): bool
    {
        // Los GET son navegación: nunca se bloquean (el visitante debe poder
        // ver todas las pantallas, incluso las de pago o invitaciones).
        if ($request->isMethodSafe()) {
            return false;
        }

        $name = (string) $request->route()?->getName();
        $uri = (string) $request->route()?->uri();

        foreach ((array) config('demo.blocked_route_patterns', []) as $pattern) {
            if ($pattern !== '' && (str_contains($name, $pattern) || str_contains($uri, $pattern))) {
                return true;
            }
        }

        return false;
    }
}
