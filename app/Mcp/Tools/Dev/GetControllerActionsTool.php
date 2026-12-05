<?php

namespace App\Mcp\Tools\Dev;

use App\Mcp\Concerns\AuditsToolUsage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use ReflectionMethod;

#[Name('get-controller-actions')]
#[Title('Get Controller Actions')]
#[Description('Lista los métodos públicos de un controller y sus rutas asociadas. Ejemplo: "PatientController", "ConsultationController".')]
#[IsReadOnly]
class GetControllerActionsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'controller' => $schema->string('Nombre del controller (e.g. "PatientController", "Clinical\\ConsultationController")'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $controllerName = trim($request->string('controller'));

        if (! $controllerName) {
            $this->audit($request, 'dev', 'get-controller-actions', compact('controllerName'), false, 'Controller vacío', $this->elapsed($startTime));

            return Response::error('Se requiere el nombre del controller.');
        }

        try {
            // Try multiple namespace patterns
            $candidates = [
                "App\\Http\\Controllers\\{$controllerName}",
                "App\\Http\\Controllers\\Clinical\\{$controllerName}",
                "App\\Http\\Controllers\\Admin\\{$controllerName}",
                "App\\Http\\Controllers\\Api\\{$controllerName}",
            ];

            $fqcn = null;
            foreach ($candidates as $candidate) {
                if (class_exists($candidate)) {
                    $fqcn = $candidate;
                    break;
                }
            }

            if (! $fqcn) {
                $this->audit($request, 'dev', 'get-controller-actions', compact('controllerName'), false, "Controller no encontrado", $this->elapsed($startTime));

                return Response::error("Controller '{$controllerName}' no encontrado en App\\Http\\Controllers\\, Clinical\\, Admin\\, o Api\\.");
            }

            // Get public methods from the controller class itself (not parents)
            $reflection = new ReflectionClass($fqcn);
            $methods = [];

            foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->class !== $fqcn) {
                    continue;
                }
                if (str_starts_with($method->getName(), '__')) {
                    continue;
                }
                $methods[] = $method->getName();
            }

            // Build a route map for this controller
            $routeMap = [];
            foreach (Route::getRoutes() as $route) {
                $action = $route->getActionName();
                if (str_contains($action, $fqcn)) {
                    $methodName = last(explode('@', $action));
                    $httpMethods = implode('|', $route->methods());
                    $routeMap[$methodName][] = [
                        'methods' => $httpMethods,
                        'uri' => $route->uri(),
                        'name' => $route->getName() ?? '-',
                        'middleware' => implode(', ', $route->gatherMiddleware()),
                    ];
                }
            }

            // Build output
            $output = "--- Controller: {$fqcn} ---\n";
            $output .= 'Métodos públicos: ' . count($methods) . "\n\n";

            foreach ($methods as $method) {
                $output .= "  {$method}()\n";
                if (isset($routeMap[$method])) {
                    foreach ($routeMap[$method] as $routeInfo) {
                        $output .= sprintf(
                            "    -> %-10s %-45s name: %-30s middleware: %s\n",
                            $routeInfo['methods'],
                            $routeInfo['uri'],
                            $routeInfo['name'],
                            $routeInfo['middleware']
                        );
                    }
                } else {
                    $output .= "    -> (sin ruta asociada)\n";
                }
            }

            // Check for routes that reference this controller but have no matching method
            $orphanRoutes = array_diff_key($routeMap, array_flip($methods));
            if (! empty($orphanRoutes)) {
                $output .= "\nRutas huérfanas (método no encontrado):\n";
                foreach ($orphanRoutes as $method => $routes) {
                    foreach ($routes as $routeInfo) {
                        $output .= "  {$method}() -> {$routeInfo['methods']} {$routeInfo['uri']}\n";
                    }
                }
            }

            $this->audit($request, 'dev', 'get-controller-actions', compact('controllerName'), true, null, $this->elapsed($startTime));

            return Response::text($output);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'dev', 'get-controller-actions', compact('controllerName'), $e, $this->elapsed($startTime), "Error inspeccionando controller '{$controllerName}'");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
