<?php

namespace App\Http\Middleware;

use Closure;
use Firebase\JWT\JWT;
use App\Models\User;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class VerifyMicroserviceJwt
{
    public function handle(Request $request, Closure $next): Response
    {
        $auth = $request->header('Authorization');

        if (! $auth || ! str_starts_with($auth, 'Bearer ')) {
            return response()->json(['error' => 'Missing token'], 401);
        }

        $token = str_replace('Bearer ', '', $auth);
        $secret = $this->getJwtSecret();

        try {
            $payload = JWT::decode($token, new Key($secret, 'HS256'));

            if (($payload->iss ?? null) !== 'exclie-voice-microservice') {
                return response()->json(['error' => 'Invalid issuer'], 401);
            }

            $userId = (int) ($payload->sub ?? 0);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Invalid token: '.$e->getMessage()], 401);
        }

        // El microservicio actúa en nombre del médico que abrió el dictado (sub = su id). La petición queda
        // autenticada como ese usuario para que el scope de visibilidad (DoctorPatientScope) y los gates apliquen
        // igual que en la pantalla. Antes no había usuario y las consultas veían a todos los pacientes
        // (revisión de seguridad 2026-11-23).
        $user = $userId > 0 ? User::find($userId) : null;
        if (! $user) {
            return response()->json(['error' => 'Unknown user'], 401);
        }
        // El JWT vive hasta 15 min: si en ese lapso desactivan la cuenta, el token deja de servir, igual que su sesión
        // web (EnsureUserIsActive) (seguimiento 2 de la revisión de seguridad, 2026-11-25).
        if (! $user->is_active) {
            return response()->json(['error' => 'Inactive user'], 401);
        }
        Auth::setUser($user);

        $request->merge(['_microservice_user_id' => $userId]);

        return $next($request);
    }

    private function getJwtSecret(): string
    {
        return Cache::remember('exclie_jwt_secret', 300, function () {
            return config('services.exclie_voice.jwt_secret') ?? env('EXCLIE_INTERNAL_JWT_SECRET');
        });
    }
}
