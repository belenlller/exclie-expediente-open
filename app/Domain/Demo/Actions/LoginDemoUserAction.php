<?php

declare(strict_types=1);

namespace App\Domain\Demo\Actions;

use App\Jobs\ResetDemoEnvironmentJob;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Entra a la cuenta demo sin password (patrón impersonate). Si el reset de
 * las 8am no corrió (no hay cron o falló), lo despacha a la queue como
 * fallback — el visitante entra de inmediato y los datos llegan en ~1 min.
 */
final class LoginDemoUserAction
{
    public function __construct(
        private readonly EnsureDemoTenantAction $ensureTenant,
        private readonly ResetDemoEnvironmentAction $reset,
    ) {}

    public function execute(Request $request): User
    {
        $user = $this->ensureTenant->execute();

        if ($this->reset->isResetDue()) {
            ResetDemoEnvironmentJob::dispatch();
            $request->session()->flash('success', 'Estamos preparando los datos de la demo — recarga la página en un minuto.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        Log::info('Demo login', ['ip' => $request->ip()]);

        return $user;
    }
}
