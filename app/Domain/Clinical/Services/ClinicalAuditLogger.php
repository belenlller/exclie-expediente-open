<?php

namespace App\Domain\Clinical\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Bitácora de escrituras clínicas en audit_logs (NOM-024 6.6.1:
 * trazabilidad y no repudio). Complementa a PatientAccessLogger (lecturas).
 *
 * Guarda qué se hizo y sobre qué (acción, entidad, ids, nombres de campos, vía y herramienta), nunca el dato
 * clínico. Excepción: los datos de identidad (nombre, fecha de nacimiento, CURP) se guardan con su valor anterior y
 * nuevo cuando la acción los reescribe (p. ej. `patient.renapo_applied`), para poder deshacer una aplicación
 * equivocada. El contenido clínico nunca entra en la bitácora. Un renglón por acción, con cadena de huellas (CadenaDeHuellas), escrito al confirmarse la transacción.
 *
 * Fail-safe: nunca debe tumbar la operación clínica por un fallo de bitácora; el fallo queda en el log del servidor.
 */
final class ClinicalAuditLogger
{
    public static function log(string $action, Model $entity, Request $request, array $context = []): void
    {
        self::logAs($request->user(), $action, $entity, $request, $context);
    }

    /**
     * Con el actor explícito: herramientas MCP (el token Sanctum no es el usuario de la sesión web), el asistente y
     * lo que corre fuera de una petición web. «A nombre de quién» es el actor; «quién» va en el contexto (`via`).
     */
    public static function logAs(?User $actor, string $action, Model $entity, ?Request $request = null, array $context = []): void
    {
        try {
            $orgId = $entity->organization_id ?? $actor?->current_organization_id;

            CadenaDeHuellas::agregar(new AuditLog([
                'organization_id' => $orgId,
                'actor_user_id' => $actor?->id,
                'action' => mb_substr($action, 0, 50),
                'entity_type' => class_basename($entity),
                'entity_id' => $entity->getKey(),
                'ip_address' => $request?->ip(),
                'user_agent' => mb_substr((string) $request?->userAgent(), 0, 255) ?: null,
                'context' => $context ?: null,
            ]), $orgId !== null ? (int) $orgId : null);
        } catch (\Throwable $e) {
            Log::error('ClinicalAuditLogger: no se pudo registrar la acción', [
                'action' => $action,
                'entidad' => class_basename($entity).'#'.$entity->getKey(),
                'actor_user_id' => $actor?->id,
                'error' => get_class($e),
            ]);
        }
    }
}
