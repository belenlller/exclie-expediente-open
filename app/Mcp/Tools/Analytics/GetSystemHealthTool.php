<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\McpAuditLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-system-health')]
#[Title('Get System Health')]
#[Description('Estado del sistema: versión PHP, versión Laravel, conexión a BD, driver de cache, conexión de colas, uso de disco en storage/, jobs fallidos y total de auditoría MCP.')]
#[IsReadOnly]
class GetSystemHealthTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);

        try {
            // PHP y Laravel
            $phpVersion = PHP_VERSION;
            $laravelVersion = app()->version();

            // Conexión a BD
            $dbStatus = 'desconectado';
            $dbDriver = config('database.default');
            try {
                DB::connection()->getPdo();
                $dbStatus = 'conectado';
            } catch (\Throwable $e) {
                $dbStatus = "error: ".class_basename($e);
            }

            // Cache driver
            $cacheDriver = config('cache.default');
            $cacheStatus = 'desconocido';
            try {
                Cache::store()->put('_health_check', true, 5);
                $cacheOk = Cache::store()->get('_health_check');
                $cacheStatus = $cacheOk ? 'operativo' : 'error';
                Cache::store()->forget('_health_check');
            } catch (\Throwable $e) {
                $cacheStatus = "error: ".class_basename($e);
            }

            // Queue connection
            $queueConnection = config('queue.default');

            // Disco: uso de storage/
            $storagePath = storage_path();
            $diskTotal = @disk_total_space($storagePath);
            $diskFree = @disk_free_space($storagePath);
            $diskUsage = [];
            if ($diskTotal && $diskFree) {
                $diskUsed = $diskTotal - $diskFree;
                $diskUsage = [
                    'total_gb' => round($diskTotal / 1073741824, 2),
                    'usado_gb' => round($diskUsed / 1073741824, 2),
                    'libre_gb' => round($diskFree / 1073741824, 2),
                    'uso_porcentaje' => round(($diskUsed / $diskTotal) * 100, 2),
                ];
            }

            // Tamaño del directorio storage/
            $storageSize = 0;
            try {
                $output = [];
                @exec("du -sb " . escapeshellarg($storagePath) . " 2>/dev/null", $output);
                if (! empty($output[0])) {
                    $parts = explode("\t", $output[0]);
                    $storageSize = (int) ($parts[0] ?? 0);
                }
            } catch (\Throwable) {
                // Silenciar error
            }

            // Failed jobs
            $failedJobsCount = 0;
            try {
                $failedJobsCount = DB::table('failed_jobs')->count();
            } catch (\Throwable) {
                // La tabla puede no existir
            }

            // MCP audit log count
            $mcpAuditCount = 0;
            try {
                $mcpAuditCount = McpAuditLog::count();
            } catch (\Throwable) {
                // La tabla puede no existir
            }

            // System load (si disponible)
            $systemLoad = null;
            if (function_exists('sys_getloadavg')) {
                $load = sys_getloadavg();
                if ($load !== false) {
                    $systemLoad = [
                        '1min' => round($load[0], 2),
                        '5min' => round($load[1], 2),
                        '15min' => round($load[2], 2),
                    ];
                }
            }

            // Memoria PHP
            $memoryUsage = [
                'actual_mb' => round(memory_get_usage(true) / 1048576, 2),
                'pico_mb' => round(memory_get_peak_usage(true) / 1048576, 2),
                'limite' => ini_get('memory_limit'),
            ];

            $result = [
                'php_version' => $phpVersion,
                'laravel_version' => $laravelVersion,
                'entorno' => app()->environment(),
                'debug_mode' => config('app.debug'),
                'base_datos' => [
                    'driver' => $dbDriver,
                    'status' => $dbStatus,
                ],
                'cache' => [
                    'driver' => $cacheDriver,
                    'status' => $cacheStatus,
                ],
                'queue' => [
                    'conexion' => $queueConnection,
                    'failed_jobs' => $failedJobsCount,
                ],
                'disco' => $diskUsage,
                'storage_size_mb' => round($storageSize / 1048576, 2),
                'memoria_php' => $memoryUsage,
                'system_load' => $systemLoad,
                'mcp_audit_logs_total' => $mcpAuditCount,
                'timestamp' => now()->toIso8601String(),
            ];

            $this->audit($request, 'analytics', 'get-system-health', [], true, null, $this->elapsed($startTime));

            return Response::json($result);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'get-system-health', [], $e, $this->elapsed($startTime), "Error obteniendo estado del sistema");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
