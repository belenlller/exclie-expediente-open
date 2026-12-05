<?php

namespace App\Http\Controllers;

use App\Domain\Clinical\Services\VoiceJwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

final class VoiceTokenController extends Controller
{
    public function __construct(
        private readonly VoiceJwtService $jwtService,
    ) {}

    public function issue(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['error' => 'Unauthorized'], 401);
        }

        // El dictado es del personal clínico (la única pantalla que pide el token es V2/VoiceDictation/Session, detrás
        // de una consulta). Antes cualquier usuario con sesión, también un paciente, recibía un token para el
        // microservicio de voz (revisión de seguridad 2026-11-23).
        if (! $user->can('access-clinical')) {
            return response()->json(['error' => 'Forbidden'], 403);
        }

        // El dictado manda el contexto del paciente a un modelo: rol clínico (ClinicalAiAccess, 2026-11-29). Antes una
        // asistente o un Administrador sacaban el token y pedían al microservicio el contexto de cualquier paciente.
        $rol = \Illuminate\Support\Facades\Gate::forUser($user)->inspect('ia-clinica');
        if ($rol->denied()) {
            return response()->json(['error' => 'Forbidden', 'message' => $rol->message()], 403);
        }

        try {
            $token = $this->jwtService->generateToken($user->id);

            return response()->json([
                'token' => $token,
                'expires_in' => 900,
            ]);
        } catch (Throwable $e) {
            Log::error('Failed to generate voice JWT', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['error' => 'Failed to generate token'], 500);
        }
    }
}
