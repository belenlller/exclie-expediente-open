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

#[Name('get-route-list')]
#[Title('Get Route List')]
#[Description('Lista las rutas registradas en Laravel. Permite filtrar por "v1", "v2" o "api".')]
#[IsReadOnly]
class GetRouteListTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'filter' => $schema->string('Filtrar rutas por: v1, v2, api (opcional)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $filter = $request->string('filter');

        try {
            Artisan::call('route:list', ['--json' => true]);
            $output = Artisan::output();

            $routes = json_decode($output, true);

            if (! is_array($routes)) {
                $this->audit($request, 'dev', 'get-route-list', compact('filter'), true, null, $this->elapsed($startTime));

                return Response::text($output);
            }

            if ($filter) {
                $filterLower = strtolower($filter);
                $routes = array_filter($routes, function (array $route) use ($filterLower): bool {
                    $uri = strtolower($route['uri'] ?? '');
                    $name = strtolower($route['name'] ?? '');

                    return match ($filterLower) {
                        'v2' => str_contains($uri, '/v2/') || str_starts_with($uri, 'v2/'),
                        'v1' => ! str_contains($uri, '/v2/') && ! str_starts_with($uri, 'v2/') && ! str_starts_with($uri, 'api/'),
                        'api' => str_starts_with($uri, 'api/'),
                        default => str_contains($uri, $filterLower) || str_contains($name, $filterLower),
                    };
                });
                $routes = array_values($routes);
            }

            $totalRoutes = count($routes);
            $header = "--- Rutas Laravel ({$totalRoutes}" . ($filter ? ", filtro: {$filter}" : '') . ") ---\n\n";

            $lines = [];
            foreach ($routes as $route) {
                $method = $route['method'] ?? 'ANY';
                $uri = $route['uri'] ?? '';
                $name = $route['name'] ?? '-';
                $action = $route['action'] ?? '-';
                $lines[] = sprintf('%-8s %-50s %-35s %s', $method, $uri, $name, $action);
            }

            $this->audit($request, 'dev', 'get-route-list', compact('filter'), true, null, $this->elapsed($startTime));

            return Response::text($header . implode("\n", $lines));
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-route-list', compact('filter'), $e, $this->elapsed($startTime), "Error obteniendo rutas");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
