<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Demo\Actions\ProvisionDemoSessionAction;
use App\Models\DemoSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class DemoSessionController extends Controller
{
    /**
     * Botón del login: provisiona un sandbox efímero y entra.
     * El rate limiting por IP vive en la ruta (throttle) + tope propio.
     */
    public function start(Request $request, string $role, ProvisionDemoSessionAction $action): RedirectResponse
    {
        if (! config('demo.enabled')) {
            return back()->with('error', 'La demostración no está disponible en este momento.');
        }

        if ($this->tooManyForIp($request)) {
            return back()->with('error', 'Ya iniciaste varias demostraciones desde esta conexión. Intenta de nuevo en un rato.');
        }

        try {
            $session = $action->execute($request, $role);
        } catch (\Throwable $e) {
            Log::error('Demo: falló la provisión', ['role' => $role, 'error' => $e->getMessage()]);

            return back()->with('error', 'No pudimos preparar la demostración. Intenta de nuevo en un momento.');
        }

        return redirect()->to($session->role === 'paciente' ? '/v2/portal' : '/v2/dashboard');
    }

    /**
     * Switch médico ↔ paciente dentro del MISMO escenario: el visitante
     * comprueba con sus ojos que el portal no muestra el SOAP.
     */
    public function switchView(Request $request): RedirectResponse
    {
        $demo = DemoSession::where('user_id', Auth::id())->whereNull('cleaned_at')->latest('id')->first();

        if (! $demo || $demo->isExpired()) {
            return back()->with('error', 'La sesión de demostración ya no está activa.');
        }

        $target = $demo->role === 'medico' ? 'paciente' : 'medico';

        $user = \App\Models\User::where('current_organization_id', $demo->organization_id)
            ->where('email', 'like', $target === 'paciente' ? 'demo-pac-%' : 'demo-med-%')
            ->first();

        if (! $user) {
            return back()->with('error', 'No encontramos la otra vista de esta demostración.');
        }

        $demo->update(['role' => $target, 'user_id' => $user->id]);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('demo_session_id', $demo->id);

        return redirect()->to($target === 'paciente' ? '/v2/portal' : '/v2/dashboard');
    }

    /** Captura de lead: el visitante pide llevarse su prueba a una cuenta real. */
    public function captureLead(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lead_name' => ['nullable', 'string', 'max:120'],
            'lead_email' => ['required', 'email', 'max:190'],
            'lead_specialty' => ['nullable', 'string', 'max:120'],
        ]);

        $demo = DemoSession::where('user_id', Auth::id())->whereNull('cleaned_at')->latest('id')->first();

        if ($demo) {
            $demo->update($data + ['lead_captured_at' => now()]);
            Log::info('Demo: lead capturado', ['demo_session_id' => $demo->id]);
        }

        return back()->with('success', '¡Gracias! Te contactamos para activar tu cuenta con tus propios datos.');
    }

    private function tooManyForIp(Request $request): bool
    {
        $max = (int) config('demo.ephemeral.max_per_ip_hourly', 3);

        return DemoSession::where('ip', $request->ip())
            ->where('created_at', '>=', now()->subHour())
            ->count() >= $max;
    }
}
