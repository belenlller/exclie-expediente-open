<?php

namespace App\Mcp\Tools\Dev;

use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-laravel-logs')]
#[Title('Get Laravel Logs')]
#[Description('Lee las últimas N líneas del archivo storage/logs/laravel.log, opcionalmente filtradas por nivel (error, warning, info, debug).')]
#[IsReadOnly]
class GetLaravelLogsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'lines' => $schema->integer('Número de líneas a retornar (default: 100)'),
            'level' => $schema->string('Nivel de log a filtrar: error, warning, info, debug (opcional)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $lines = $request->integer('lines') ?: 100;
        $level = $request->string('level');

        try {
            $logPath = storage_path('logs/laravel.log');

            if (! file_exists($logPath)) {
                $this->audit($request, 'dev', 'get-laravel-logs', compact('lines', 'level'), true, null, $this->elapsed($startTime));

                return Response::text('El archivo laravel.log no existe.');
            }

            $fileLines = file($logPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

            if ($fileLines === false) {
                $this->audit($request, 'dev', 'get-laravel-logs', compact('lines', 'level'), false, 'No se pudo leer el archivo de log', $this->elapsed($startTime));

                return Response::error('No se pudo leer el archivo de log.');
            }

            if ($level) {
                $levelUpper = strtoupper($level);
                $fileLines = array_filter($fileLines, function (string $line) use ($levelUpper): bool {
                    return str_contains(strtoupper($line), ".{$levelUpper}:")
                        || str_contains(strtoupper($line), "[{$levelUpper}]");
                });
            }

            $result = array_slice($fileLines, -$lines);
            $output = implode("\n", $result);

            $totalLines = count($fileLines);
            $returnedLines = count($result);
            $header = "--- Laravel Log ({$returnedLines} de {$totalLines} líneas" . ($level ? ", filtrado: {$level}" : '') . ") ---\n\n";

            $this->audit($request, 'dev', 'get-laravel-logs', compact('lines', 'level'), true, null, $this->elapsed($startTime));

            return Response::text($header . $output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-laravel-logs', compact('lines', 'level'), $e, $this->elapsed($startTime), "Error leyendo logs");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
