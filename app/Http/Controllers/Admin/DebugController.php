<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DebugController extends Controller
{
    /**
     * Display the debug dashboard for super admins.
     */
    public function index()
    {
        $this->authorizeSuperAdmin();

        $routes = $this->getAllRoutes();
        $roles = Role::with('permissions')->get();
        $permissions = Permission::all();

        return Inertia::render('Admin/Debug/Index', [
            'routes' => $routes,
            'roles' => $roles,
            'permissions' => $permissions,
            'stats' => [
                'totalRoutes' => count($routes),
                'totalRoles' => $roles->count(),
                'totalPermissions' => $permissions->count(),
                'webRoutes' => count(array_filter($routes, fn ($r) => $r['type'] === 'web')),
                'apiRoutes' => count(array_filter($routes, fn ($r) => $r['type'] === 'api')),
            ],
        ]);
    }

    /**
     * Solo Super Admin (el menú ya lo mostraba solo a Super Admin). Las rutas /admin/debug* y /v2/admin/debug viven en
     * grupos que admiten Médico, Asistente y Enfermería, y el panel entrega todas las rutas, roles, permisos y rutas de
     * archivo del servidor. Se revisa aquí porque la ruta V2 llama a index() directo (revisión de seguridad 2026-11-23).
     */
    private function authorizeSuperAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('Super Admin'), 403);
    }

    /**
     * Get all registered routes with their middleware and permission info.
     */
    private function getAllRoutes(): array
    {
        $routes = [];
        $router = app(Router::class);

        foreach ($router->getRoutes() as $route) {
            try {
                $middleware = $route->gatherMiddleware();
            } catch (\Throwable $e) {
                $middleware = ['[error: '.$e->getMessage().']'];
            }
            $roles = $this->extractRolesFromMiddleware($middleware);
            $permissions = $this->extractPermissionsFromMiddleware($middleware);

            $routes[] = [
                'uri' => $route->uri(),
                'name' => $route->getName(),
                'methods' => $route->methods(),
                'action' => $this->getActionName($route),
                'middleware' => $middleware,
                'roles' => $roles,
                'permissions' => $permissions,
                'type' => $this->getRouteType($route),
                'hasAuth' => in_array('auth', $middleware) || in_array('auth:sanctum', $middleware),
                'hasVerified' => in_array('verified', $middleware),
            ];
        }

        // Sort by type and then by URI
        usort($routes, function ($a, $b) {
            if ($a['type'] !== $b['type']) {
                return $a['type'] <=> $b['type'];
            }

            return $a['uri'] <=> $b['uri'];
        });

        return $routes;
    }

    /**
     * Extract role requirements from middleware.
     */
    private function extractRolesFromMiddleware(array $middleware): array
    {
        $roles = [];

        foreach ($middleware as $m) {
            if (str_starts_with($m, 'role:')) {
                $roleString = substr($m, 5);
                $roles = array_merge($roles, explode(',', $roleString));
            }
        }

        return array_unique(array_map('trim', $roles));
    }

    /**
     * Extract permission requirements from middleware.
     */
    private function extractPermissionsFromMiddleware(array $middleware): array
    {
        $permissions = [];

        foreach ($middleware as $m) {
            if (str_starts_with($m, 'permission:')) {
                $permString = substr($m, 11);
                $permissions = array_merge($permissions, explode(',', $permString));
            } elseif (str_starts_with($m, 'can:')) {
                $permissions[] = substr($m, 4);
            }
        }

        return array_unique(array_map('trim', $permissions));
    }

    /**
     * Get the controller action name.
     */
    private function getActionName($route): string
    {
        $action = $route->getActionName();

        if ($action === 'Closure') {
            return 'Closure';
        }

        // Simplify the action name
        $action = str_replace('App\\Http\\Controllers\\', '', $action);
        $action = str_replace('Illuminate\\Foundation\\Auth\\', '', $action);

        return $action;
    }

    /**
     * Determine if route is web or api.
     */
    private function getRouteType($route): string
    {
        try {
            $middleware = $route->gatherMiddleware();
        } catch (\Throwable $e) {
            $middleware = ['[error: '.$e->getMessage().']'];
        }

        foreach ($middleware as $m) {
            if (str_contains($m, 'api')) {
                return 'api';
            }
        }

        // Check if URI starts with api/
        if (str_starts_with($route->uri(), 'api/')) {
            return 'api';
        }

        return 'web';
    }

    /**
     * Test access to a specific route.
     */
    public function testRouteAccess(Request $request)
    {
        $this->authorizeSuperAdmin();

        $request->validate([
            'route_name' => 'required|string',
            'role' => 'nullable|string',
        ]);

        $routeName = $request->input('route_name');
        $roleName = $request->input('role');

        // Check if route exists
        if (! Route::has($routeName)) {
            return response()->json([
                'exists' => false,
                'message' => 'La ruta no existe',
            ]);
        }

        $route = Route::getRoutes()->getByName($routeName);
        try {
            $middleware = $route->gatherMiddleware();
        } catch (\Throwable $e) {
            $middleware = ['[error: '.$e->getMessage().']'];
        }

        return response()->json([
            'exists' => true,
            'route' => [
                'uri' => $route->uri(),
                'methods' => $route->methods(),
                'middleware' => $middleware,
                'roles' => $this->extractRolesFromMiddleware($middleware),
                'permissions' => $this->extractPermissionsFromMiddleware($middleware),
            ],
            'tested_with_role' => $roleName,
            'message' => $roleName
                ? "Ruta verificada con rol: {$roleName}"
                : 'Ruta verificada sin rol específico',
        ]);
    }

    /**
     * Get all available views/pages in the system.
     */
    public function getViews()
    {
        $this->authorizeSuperAdmin();

        $viewsPath = resource_path('js/Pages');
        $views = $this->scanViewsDirectory($viewsPath);

        return response()->json([
            'views' => $views,
            'count' => count($views),
        ]);
    }

    /**
     * Recursively scan views directory.
     */
    private function scanViewsDirectory(string $path, string $prefix = ''): array
    {
        $views = [];

        if (! is_dir($path)) {
            return $views;
        }

        $items = scandir($path);

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $fullPath = $path.'/'.$item;
            $viewName = $prefix ? $prefix.'/'.$item : $item;

            if (is_dir($fullPath)) {
                $views = array_merge($views, $this->scanViewsDirectory($fullPath, $viewName));
            } elseif (str_ends_with($item, '.vue')) {
                $views[] = [
                    'name' => str_replace('.vue', '', $viewName),
                    'path' => str_replace(resource_path('js/Pages/'), '', $fullPath),
                    'full_path' => $fullPath,
                ];
            }
        }

        return $views;
    }
}
