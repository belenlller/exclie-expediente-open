<?php

namespace App\Mcp\Concerns;

use App\Mcp\Exceptions\ToolArgumentException;
use App\Models\McpAuditLog;
use App\Support\SafeClientError;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use PDOException;
use Throwable;

trait AuditsToolUsage
{
    protected function audit(Request $request, string $server, string $tool, array $sanitizedInput, bool $success = true, ?string $error = null, ?int $responseTimeMs = null): void
    {
        McpAuditLog::create([
            'user_id' => $request->user()?->id,
            'server' => $server,
            'tool' => $tool,
            'input' => $sanitizedInput,
            'ip_address' => request()->ip(),
            'response_time_ms' => $responseTimeMs,
            'success' => $success,
            'error_message' => $error,
        ]);
    }

    /**
     * Falla de una herramienta (revisión del 2026-11-29). El mensaje de una excepción puede traer el SQL con sus valores
     * (QueryException), es decir contenido clínico, y antes iba tal cual a mcp_audit_logs.error_message y al cliente.
     * Es el único mecanismo de error de las herramientas MCP (une lo de B5 de la revisión de acceso a la IA):
     *  - la bitácora de herramientas guarda solo clase y código del error;
     *  - al cliente llegan solo los mensajes escritos para el usuario, que nombran campos y reglas, nunca valores: los
     *    de argumentos (ToolArgumentException) y los que deja pasar SafeClientError::message (validación, autorización,
     *    abort() y la oposición del paciente a la IA); lo demás recibe SafeClientError::GENERIC con la referencia;
     *  - el registro del servidor guarda el detalle sin contenido: herramienta, usuario, clase, códigos y archivo:línea.
     */
    protected function toolFailure(Request $request, string $server, string $tool, array $sanitizedInput, Throwable $e, ?int $responseTimeMs, string $what): Response
    {
        $summary = $this->errorSummary($e);

        $this->audit($request, $server, $tool, $sanitizedInput, false, $summary, $responseTimeMs);

        if ($e instanceof ToolArgumentException) {
            return Response::error("{$what}: {$e->getMessage()}");
        }

        $forUser = SafeClientError::message($e);
        if ($forUser !== '' && $forUser !== SafeClientError::GENERIC) {
            return Response::error("{$what}: {$forUser}");
        }

        Log::error('Herramienta MCP falló', [
            'server' => $server,
            'tool' => $tool,
            'user_id' => $request->user()?->id,
            'error' => $summary,
            'exception' => $e::class,
            'at' => str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine(),
        ]);

        return Response::error("{$what}: ".SafeClientError::GENERIC." Referencia: {$summary}.");
    }

    /** Clase y código del error, sin mensaje: «QueryException SQLSTATE 22003/1264», «RuntimeException». */
    protected function errorSummary(Throwable $e): string
    {
        $summary = class_basename($e);

        if ($e instanceof PDOException) {
            $sqlState = $e->errorInfo[0] ?? $e->getCode();
            $driverCode = $e->errorInfo[1] ?? null;

            return "{$summary} SQLSTATE {$sqlState}".($driverCode !== null ? "/{$driverCode}" : '');
        }

        $code = $e->getCode();

        return is_int($code) && $code !== 0 ? "{$summary} (código {$code})" : $summary;
    }

    protected function sanitizeInput(array $input, array $redactKeys = ['password', 'token', 'secret', 'key']): array
    {
        return collect($input)->map(function ($value, $key) use ($redactKeys) {
            if (in_array(strtolower($key), $redactKeys, true)) {
                return '***REDACTED***';
            }

            return is_array($value) ? $this->sanitizeInput($value, $redactKeys) : $value;
        })->all();
    }
}
