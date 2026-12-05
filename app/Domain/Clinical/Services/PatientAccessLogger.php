<?php

namespace App\Domain\Clinical\Services;

use App\Models\Patient;
use App\Models\PatientRecordView;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Registra lecturas de expediente para auditoría NOM-004 (patient_record_views).
 *
 * Una lectura por acción, con cadena de huellas (CadenaDeHuellas). Guarda quién, qué paciente, qué acción y, cuando
 * no fue la pantalla, por qué vía (residente, doctor_virtual, mcp) y con qué herramienta; nunca lo que se leyó.
 *
 * Fail-safe: nunca debe tumbar la vista clínica por un fallo de bitácora; el fallo queda en el log del servidor.
 */
final class PatientAccessLogger
{
    public const VIA_RESIDENTE = 'residente';

    public const VIA_DOCTOR_VIRTUAL = 'doctor_virtual';

    public const VIA_MCP = 'mcp';

    public static function log(Patient|int $patient, string $action, Request $request, ?string $via = null, ?string $tool = null): void
    {
        self::logAs($request->user(), $patient, $action, $request, $via, $tool);
    }

    /** Con el usuario explícito: herramientas MCP (token Sanctum) y el asistente, que leen a nombre del médico. */
    public static function logAs(?User $user, Patient|int $patient, string $action, ?Request $request = null, ?string $via = null, ?string $tool = null): void
    {
        try {
            if (! $user) {
                return;
            }

            $patientId = $patient instanceof Patient ? $patient->id : $patient;
            $orgId = $patient instanceof Patient
                ? $patient->organization_id
                : $user->current_organization_id;

            CadenaDeHuellas::agregar(new PatientRecordView([
                'patient_id' => $patientId,
                'user_id' => $user->id,
                'organization_id' => $orgId,
                'action' => mb_substr($action, 0, 50),
                'route' => mb_substr((string) $request?->route()?->getName(), 0, 100) ?: null,
                'ip' => $request?->ip(),
                'user_agent' => mb_substr((string) $request?->userAgent(), 0, 255) ?: null,
                'via' => $via !== null ? mb_substr($via, 0, 30) : null,
                'tool' => $tool !== null ? mb_substr($tool, 0, 80) : null,
            ]), $orgId !== null ? (int) $orgId : null);
        } catch (\Throwable $e) {
            Log::error('PatientAccessLogger: no se pudo registrar acceso', [
                'action' => $action,
                'patient_id' => $patient instanceof Patient ? $patient->id : $patient,
                'user_id' => $user?->id,
                'error' => get_class($e),
            ]);
        }
    }
}
