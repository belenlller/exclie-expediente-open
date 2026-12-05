<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Nadie entra sin contraseña por una puerta de desarrollo o de demostración que quedó abierta.
 *
 * El repositorio traía atajos que iniciaban sesión por código: un login de administrador en `APP_ENV=local` (el valor
 * de `.env.example`), un «login mágico» con un token fijo escrito en el código (local y staging), un middleware de
 * acceso automático como el usuario 1 y un servidor MCP de diagnóstico (lee la configuración, con sus llaves, y los
 * registros) abierto a cualquier token en local y staging. Estas pruebas fijan que ya no existen o que vienen
 * cerrados por omisión.
 */
class SinAccesoSinContrasenaTest extends TestCase
{
    use RefreshDatabase;

    private const RUTAS_DE_DESARROLLO = ['dev/login-admin', 'audit/magic-login/{token}', 'dev/gcs-smoke-test'];

    public function test_no_existen_rutas_de_desarrollo_que_inician_sesion(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->all();
        foreach (self::RUTAS_DE_DESARROLLO as $uri) {
            $this->assertNotContains($uri, $uris, "La ruta de desarrollo {$uri} no debe existir.");
        }

        // Aunque la instalación corra en local (el valor de .env.example), esas direcciones no responden.
        $this->app['env'] = 'local';
        $this->get('/dev/login-admin')->assertNotFound();
        $this->get('/audit/magic-login/cualquier-token')->assertNotFound();
        $this->assertGuest();
    }

    public function test_los_archivos_de_rutas_no_inician_sesion_por_codigo(): void
    {
        $hallazgos = [];
        foreach (Finder::create()->files()->in(base_path('routes'))->name('*.php') as $archivo) {
            foreach (preg_split('/\R/', $archivo->getContents()) as $i => $linea) {
                if (preg_match('/Auth::login\(|loginUsingId\(|->login\(\$/', $linea)) {
                    $hallazgos[] = $archivo->getRelativePathname().':'.($i + 1);
                }
            }
        }
        $this->assertSame([], $hallazgos, 'Las rutas no deben iniciar sesión por código.');
    }

    public function test_no_hay_acceso_automatico_por_usuario(): void
    {
        $this->assertFalse(class_exists(\App\Http\Middleware\AutoLoginMiddleware::class));

        $hallazgos = [];
        foreach (Finder::create()->files()->in([app_path(), base_path('bootstrap')])->name('*.php') as $archivo) {
            if (str_contains($archivo->getContents(), 'loginUsingId(')) {
                $hallazgos[] = $archivo->getRelativePathname();
            }
        }
        $this->assertSame([], $hallazgos, 'Ningún código debe entrar como un usuario por su id.');
    }

    public function test_el_acceso_de_demostracion_viene_cerrado_por_omision(): void
    {
        $this->assertFalse((bool) config('demo.enabled'));
        $this->assertStringContainsString("env('DEMO_ENABLED', false)", file_get_contents(config_path('demo.php')));
        $this->assertMatchesRegularExpression('/^DEMO_ENABLED=false$/m', file_get_contents(base_path('.env.example')));

        $this->post('/v2/demo-login')->assertNotFound();
        $this->assertGuest();
    }

    public function test_el_mcp_de_diagnostico_no_se_registra_sin_bandera_y_pide_super_admin(): void
    {
        $this->app['env'] = 'local';

        config(['app.mcp_dev_enabled' => false]);
        require base_path('routes/ai.php');
        $this->assertNull($this->rutaMcpDev(), 'Sin MCP_DEV_ENABLED el servidor de diagnóstico no debe existir.');

        config(['app.mcp_dev_enabled' => true]);
        require base_path('routes/ai.php');
        $ruta = $this->rutaMcpDev();
        $this->assertNotNull($ruta);
        $this->assertContains('role:Super Admin', $ruta->gatherMiddleware());
    }

    private function rutaMcpDev(): ?\Illuminate\Routing\Route
    {
        Route::getRoutes()->refreshNameLookups();

        return collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => $r->uri() === 'mcp/dev' && in_array('POST', $r->methods(), true));
    }
}
