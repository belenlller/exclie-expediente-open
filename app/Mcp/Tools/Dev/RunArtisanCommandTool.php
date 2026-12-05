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

#[Name('run-artisan-command')]
#[Title('Run Artisan Command')]
#[Description('Ejecuta comandos Artisan de una whitelist estricta. Comandos permitidos: route:list, migrate:status, config:show, schedule:list, queue:failed, cache:clear, config:clear, route:clear, view:clear, optimize:clear, about.')]
class RunArtisanCommandTool extends Tool
{
    use AuditsToolUsage;

    private const ALLOWED_COMMANDS = [
        'route:list',
        'migrate:status',
        'config:show',
        'schedule:list',
        'queue:failed',
        'cache:clear',
        'config:clear',
        'route:clear',
        'view:clear',
        'optimize:clear',
        'about',
    ];

    public function schema(JsonSchema $schema): array
    {
        return [
            'command' => $schema->string('Comando Artisan a ejecutar (debe estar en la whitelist)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $command = trim($request->string('command'));

        if (! $command) {
            $this->audit($request, 'dev', 'run-artisan-command', compact('command'), false, 'Comando vacío', $this->elapsed($startTime));

            return Response::error('Se requiere especificar un comando.');
        }

        // Extract the base command (first part before any arguments)
        $parts = explode(' ', $command);
        $baseCommand = $parts[0];

        if (! in_array($baseCommand, self::ALLOWED_COMMANDS, true)) {
            $allowed = implode(', ', self::ALLOWED_COMMANDS);
            $this->audit($request, 'dev', 'run-artisan-command', compact('command'), false, "Comando no permitido: {$baseCommand}", $this->elapsed($startTime));

            return Response::error("Comando '{$baseCommand}' no permitido. Comandos válidos: {$allowed}");
        }

        try {
            // Parse command and arguments
            $arguments = [];
            if ($baseCommand === 'route:list') {
                $arguments['--no-ansi'] = true;
            }
            if ($baseCommand === 'migrate:status') {
                $arguments['--no-ansi'] = true;
            }

            Artisan::call($baseCommand, $arguments);
            $output = Artisan::output();

            $this->audit($request, 'dev', 'run-artisan-command', compact('command'), true, null, $this->elapsed($startTime));

            return Response::text("--- artisan {$baseCommand} ---\n\n" . $output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'run-artisan-command', compact('command'), $e, $this->elapsed($startTime), "Error ejecutando '{$baseCommand}'");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
