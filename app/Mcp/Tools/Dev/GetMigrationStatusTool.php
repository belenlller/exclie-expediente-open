<?php

namespace App\Mcp\Tools\Dev;

use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Artisan;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-migration-status')]
#[Title('Get Migration Status')]
#[Description('Muestra el estado de todas las migraciones de la base de datos (ejecutadas y pendientes).')]
#[IsReadOnly]
class GetMigrationStatusTool extends Tool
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
            Artisan::call('migrate:status', ['--no-ansi' => true]);
            $output = Artisan::output();

            $this->audit($request, 'dev', 'get-migration-status', [], true, null, $this->elapsed($startTime));

            return Response::text("--- Estado de Migraciones ---\n\n" . $output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-migration-status', [], $e, $this->elapsed($startTime), "Error obteniendo estado de migraciones");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
