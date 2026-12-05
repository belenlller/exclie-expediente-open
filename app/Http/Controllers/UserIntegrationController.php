<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateCalendarSettingsRequest;
use App\Http\Requests\UpdateIntegrationPreferencesRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserIntegrationController extends Controller
{
    /**
     * Los middleware se aplican en las rutas.
     */

    /**
     * Obtener todas las integraciones del usuario autenticado.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $integrations = [
            'google' => [
                'connected' => ! empty($user->google_id),
                'calendar_enabled' => $user->google_calendar_enabled ?? false,
            ],
            'calendar' => [
                'default_calendar_id' => $user->default_calendar_id,
                'sync_appointments' => $user->sync_appointments ?? true,
                'sync_consultations' => $user->sync_consultations ?? true,
                'reminder_time' => $user->reminder_time ?? 15,
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $integrations,
        ]);
    }

    /**
     * Verificar estado de integración con Google.
     */
    public function getGoogleStatus(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $isConnected = ! empty($user->google_id);
        $hasValidToken = ! empty($user->google_token);
        $hasRefreshToken = ! empty($user->google_refresh_token);

        // Verificar si el token está próximo a expirar (tokens de Google expiran en 3600 segundos)
        $tokenExpired = false;
        $tokenExpiresAt = $user->google_token_expires_at;

        if ($tokenExpiresAt && now()->gte($tokenExpiresAt)) {
            $tokenExpired = true;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'connected' => $isConnected,
                'has_valid_token' => $hasValidToken && ! $tokenExpired,
                'has_refresh_token' => $hasRefreshToken,
                'token_expired' => $tokenExpired,
                'token_expires_at' => $tokenExpiresAt?->toIso8601String(),
                'calendar_enabled' => $user->google_calendar_enabled ?? false,
                'email' => $isConnected ? $user->google_email : null,
            ],
        ]);
    }

    /**
     * Desconectar la cuenta de Google (limpiar tokens).
     */
    public function disconnectGoogle(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Limpiar todos los campos relacionados con Google.
        // forceFill: estos campos no son mass-assignable (antes el update()
        // los descartaba en silencio y los tokens seguían guardados, H-013).
        // Solo columnas que existen: default_calendar_id no tiene migración.
        $user->forceFill([
            'google_id' => null,
            'google_email' => null,
            'google_token' => null,
            'google_refresh_token' => null,
            'google_token_expires_at' => null,
            'google_calendar_enabled' => false,
            'google_granted_scopes' => null,
        ])->save();

        return response()->json([
            'success' => true,
            'message' => 'Cuenta de Google desconectada exitosamente.',
        ]);
    }

    /**
     * Actualizar preferencias de integración.
     */
    public function updatePreferences(UpdateIntegrationPreferencesRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        if (! empty($data['google_calendar_enabled']) && empty($user->google_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Debe conectar su cuenta de Google antes de habilitar el calendario.',
            ], 422);
        }

        $user->update($data);

        return response()->json(['success' => true, 'message' => 'Preferencias actualizadas exitosamente.', 'data' => $data]);
    }

    /**
     * Obtener configuración de calendario.
     */
    public function getCalendarSettings(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'google_calendar_enabled' => $user->google_calendar_enabled ?? false,
                'default_calendar_id' => $user->default_calendar_id,
                'sync_appointments' => $user->sync_appointments ?? true,
                'sync_consultations' => $user->sync_consultations ?? true,
                'reminder_time' => $user->reminder_time ?? 15,
                'is_connected' => ! empty($user->google_id),
            ],
        ]);
    }

    /**
     * Actualizar configuración de calendario.
     */
    public function updateCalendarSettings(UpdateCalendarSettingsRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_if(empty($user->google_id), 422, 'Debe conectar su cuenta de Google para configurar el calendario.');

        $data = $request->validated();
        $user->update($data);

        return response()->json(['success' => true, 'message' => 'Configuración de calendario actualizada exitosamente.', 'data' => $data]);
    }

    /**
     * Sincronizar manualmente con Google Calendar.
     */
    public function syncCalendar(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        // Verificar que el usuario está conectado a Google
        if (empty($user->google_id)) {
            return response()->json([
                'success' => false,
                'message' => 'No hay cuenta de Google conectada.',
            ], 422);
        }

        // Verificar que el calendario está habilitado
        if (! ($user->google_calendar_enabled ?? false)) {
            return response()->json([
                'success' => false,
                'message' => 'La sincronización de calendario no está habilitada.',
            ], 422);
        }

        // Verificar que tiene token válido
        if (empty($user->google_token)) {
            return response()->json([
                'success' => false,
                'message' => 'No hay token de acceso válido. Por favor, reconecte su cuenta de Google.',
            ], 422);
        }

        try {
            // Aquí se implementaría la lógica de sincronización real
            // Por ahora retornamos un mensaje de éxito simulado

            // TODO: Implementar GoogleCalendarService para sincronización real
            // $syncResult = app(GoogleCalendarService::class)->sync($user);

            return response()->json([
                'success' => true,
                'message' => 'Sincronización completada exitosamente.',
                'data' => [
                    'synced_at' => now()->toIso8601String(),
                    'appointments_synced' => 0,
                    'consultations_synced' => 0,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al sincronizar con Google Calendar: '.$e->getMessage(),
            ], 500);
        }
    }
}
