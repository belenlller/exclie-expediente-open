<?php

namespace App\Listeners;

use App\Models\User;
use App\Models\UserLoginLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LogUserAuthActivity
{
    public function __construct(private Request $request) {}

    public function handleLogin(Login $event): void
    {
        /** @var User|null $user */
        $user = $event->user;
        if (! $user) {
            return;
        }

        $ip = $this->request->ip() ?? '0.0.0.0';
        $ua = $this->request->userAgent();
        $now = now();

        UserLoginLog::create([
            'user_id' => $user->id,
            'status' => 'success',
            'ip_address' => $ip,
            'user_agent' => $ua,
            'device_type' => $this->detectDeviceType($ua),
            'occurred_at' => $now,
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['last_login_at' => $now]);
    }

    public function handleLogout(Logout $event): void
    {
        /** @var User|null $user */
        $user = $event->user;
        if (! $user) {
            return;
        }

        $ip = $this->request->ip() ?? '0.0.0.0';
        $ua = $this->request->userAgent();
        $now = now();

        $lastLogin = UserLoginLog::query()
            ->where('user_id', $user->id)
            ->where('status', 'success')
            ->orderByDesc('occurred_at')
            ->first();

        $duration = null;
        if ($lastLogin) {
            $hasLaterLogout = UserLoginLog::query()
                ->where('user_id', $user->id)
                ->where('status', 'logout')
                ->where('occurred_at', '>', $lastLogin->occurred_at)
                ->exists();

            if (! $hasLaterLogout) {
                $duration = max(0, (int) $now->diffInSeconds($lastLogin->occurred_at, true));
            }
        }

        UserLoginLog::create([
            'user_id' => $user->id,
            'status' => 'logout',
            'ip_address' => $ip,
            'user_agent' => $ua,
            'device_type' => $this->detectDeviceType($ua),
            'session_duration_seconds' => $duration,
            'occurred_at' => $now,
        ]);
    }

    public function handleFailed(Failed $event): void
    {
        $ip = $this->request->ip() ?? '0.0.0.0';
        $ua = $this->request->userAgent();
        $email = $event->credentials['email'] ?? null;

        UserLoginLog::create([
            'user_id' => $event->user?->getAuthIdentifier(),
            'email_attempted' => is_string($email) ? mb_substr($email, 0, 255) : null,
            'status' => 'failed',
            'ip_address' => $ip,
            'user_agent' => $ua,
            'device_type' => $this->detectDeviceType($ua),
            'occurred_at' => now(),
        ]);
    }

    /**
     * Intento rechazado por el bloqueo de 5 intentos (LoginRequest::ensureIsNotRateLimited dispara Lockout y no llega a
     * Auth::attempt, así que no hay evento Failed). Queda como 'failed', con los mismos campos que un fallo normal: el
     * ENUM de status no tiene 'lockout' y agregarlo sería cambiar la columna. En laravel.log el controlador ya lo
     * distingue ('Authentication failed', reason 'bloqueo') (seguimiento 2 de la revisión de seguridad, 2026-11-25).
     *
     * Se registra en AppServiceProvider, como los demás métodos de esta clase; el descubrimiento automático de eventos
     * está apagado desde el 2026-11-25 (EventosUnaSolaVezTest), así que el nombre ya no tiene que esquivar «handle*».
     */
    public function logLockout(Lockout $event): void
    {
        $email = $event->request->input('email');
        $email = is_string($email) ? $email : null;
        $user = $email !== null && $email !== ''
            ? Auth::getProvider()->retrieveByCredentials(['email' => $email])
            : null;

        $ip = $this->request->ip() ?? '0.0.0.0';
        $ua = $this->request->userAgent();

        UserLoginLog::create([
            'user_id' => $user?->getAuthIdentifier(),
            'email_attempted' => $email !== null ? mb_substr($email, 0, 255) : null,
            'status' => 'failed',
            'ip_address' => $ip,
            'user_agent' => $ua,
            'device_type' => $this->detectDeviceType($ua),
            'occurred_at' => now(),
        ]);
    }

    private function detectDeviceType(?string $ua): ?string
    {
        if (! $ua) {
            return null;
        }

        if (preg_match('/(bot|crawl|spider|slurp|mediapartners)/i', $ua)) {
            return 'bot';
        }

        if (stripos($ua, 'iPad') !== false || stripos($ua, 'Tablet') !== false) {
            return 'tablet';
        }

        if (stripos($ua, 'Mobile') !== false) {
            return 'mobile';
        }

        return 'desktop';
    }
}
