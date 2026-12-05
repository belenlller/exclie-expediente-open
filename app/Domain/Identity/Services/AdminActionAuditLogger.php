<?php

namespace App\Domain\Identity\Services;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Bitácora de acciones sensibles de Super Admin sobre cuentas de usuario:
 * impersonate / stop-impersonate / reset de contraseña / force-logout.
 *
 * Escribe en audit_logs (append-only, NOM-024 6.6.1: trazabilidad y no repudio;
 * GIIS-A004). Antes, estas acciones solo quedaban —si acaso— en laravel.log,
 * fuera de la bitácora inmutable (deuda #4 del Resumen de Arquitectura, meta M-003).
 *
 * El actor es EXPLÍCITO: nunca se deriva de $request->user(), porque impersonate()
 * reemplaza el usuario autenticado a mitad de la operación y derivarlo registraría
 * al objetivo como actor.
 *
 * Fail-safe: un fallo de bitácora nunca debe tumbar la acción administrativa.
 */
final class AdminActionAuditLogger
{
    public static function log(
        User $actor,
        string $action,
        ?User $target,
        Request $request,
        array $context = []
    ): void {
        try {
            $orgId = $actor->current_organization_id ?? $target?->current_organization_id;

            // Con cadena de huellas, escrito al confirmarse la transacción en curso (CadenaDeHuellas).
            CadenaDeHuellas::agregar(new AuditLog([
                'organization_id' => $orgId,
                'actor_user_id' => $actor->id,
                'action' => mb_substr($action, 0, 50),
                'entity_type' => 'User',
                'entity_id' => $target?->id,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255) ?: null,
                'context' => $context ?: null,
            ]), $orgId !== null ? (int) $orgId : null);
        } catch (\Throwable $e) {
            Log::error('AdminActionAuditLogger: no se pudo registrar la acción admin', [
                'action' => $action,
                'actor_user_id' => $actor->id,
                'error' => get_class($e),
            ]);
        }
    }
}
