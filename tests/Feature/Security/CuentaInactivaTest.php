<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seguimiento de la revisión de seguridad 2026-11-25: ¿una cuenta desactivada (is_active = 0) sigue entrando?
 *  - Por sesión (grupo web): no. EnsureUserIsActive va en el grupo web (bootstrap/app.php) y toda ruta con sesión
 *    autenticada pasa por él; con la sesión viva, la siguiente petición la cierra y manda al login.
 *  - Por token Sanctum (/api/v1/*, /mcp/emr, /api/patient/*): fuera del grupo web no hay EnsureUserIsActive. Las
 *    pruebas del grupo «pendiente» dicen lo que debe pasar (401) y se saltan mientras no se fusione la rama
 *    origin/fix/app-paciente-tokens-2026-11-23 (App\Models\PersonalAccessToken::allowsAuthentication y
 *    Sanctum::authenticateAccessTokensUsing), que lo arregla. Se activan solas al llegar ese método (ver pendiente()).
 * Datos ficticios.
 */
class CuentaInactivaTest extends TestCase
{
    use RefreshDatabase;

    private const RAMA_QUE_LO_ARREGLA = 'origin/fix/app-paciente-tokens-2026-11-23';

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['email' => uniqid('inactivo').'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    // (a) Sesión: grupo web

    public function test_con_la_sesion_viva_una_cuenta_desactivada_sale_y_va_al_login(): void
    {
        $u = $this->usuario('Médico');
        $this->actingAs($u)->get(route('settings.ui'))->assertOk();

        $u->forceFill(['is_active' => false])->save();

        $this->get(route('settings.ui'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_toda_ruta_autenticada_con_sesion_pasa_por_ensure_user_is_active(): void
    {
        $this->assertContains(EnsureUserIsActive::class, Route::getMiddlewareGroups()['web']);

        // Solo el middleware declarado en la ruta (y sus grupos), sin instanciar controladores.
        $conWeb = 0;
        $excluyen = [];
        $sinWeb = [];
        foreach (Route::getRoutes() as $route) {
            $declarado = $route->middleware();
            $autentica = array_filter($declarado, fn ($m) => is_string($m)
                && ($m === 'auth' || str_starts_with($m, 'auth:') || str_starts_with($m, Authenticate::class)));
            if ($autentica === []) {
                continue;
            }
            $nombre = implode('|', $route->methods()).' '.$route->uri();
            if (! in_array('web', $declarado, true)) {
                $sinWeb[] = $route->uri();

                continue;
            }
            $conWeb++;
            if (in_array(EnsureUserIsActive::class, $route->excludedMiddleware(), true)) {
                $excluyen[] = $nombre;
            }
        }

        $this->assertGreaterThan(100, $conWeb, 'se esperaban cientos de rutas autenticadas en el grupo web');
        $this->assertSame([], $excluyen, 'Rutas web que se saltan EnsureUserIsActive');

        // Las autenticadas fuera del grupo web son solo las de token (API y MCP): las cubre (b).
        $otras = array_values(array_filter($sinWeb, fn ($uri) => ! str_starts_with($uri, 'api/') && ! str_starts_with($uri, 'mcp/')));
        $this->assertSame([], $otras, 'Rutas autenticadas fuera del grupo web que no son API ni MCP');
    }

    // (b) Token Sanctum: fuera del grupo web

    /**
     * Se activan solas en cuanto exista el arreglo (seguimiento 2, 2026-11-25): la rama que lo trae agrega
     * App\Models\PersonalAccessToken::allowsAuthentication. Con la clase y el método presentes las pruebas corren y, si
     * el token de una cuenta desactivada sigue entrando, fallan; antes se saltaban siempre y nadie se enteraba.
     */
    private function pendiente(): void
    {
        $modelo = 'App\\Models\\PersonalAccessToken';
        if (class_exists($modelo) && method_exists($modelo, 'allowsAuthentication')) {
            return;
        }

        $this->markTestSkipped('Un token Sanctum de una cuenta desactivada sigue entrando (200). Lo arregla '
            .self::RAMA_QUE_LO_ARREGLA.' (App\\Models\\PersonalAccessToken::allowsAuthentication), sin fusionar al 2026-11-25.');
    }

    #[Group('pendiente')]
    public function test_el_token_de_un_medico_desactivado_no_entra_a_la_api_v1(): void
    {
        $this->pendiente();

        $u = $this->usuario('Médico');
        $token = $u->createToken('prueba')->plainTextToken;
        $u->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/v1/medications/search?q=paracetamol')->assertUnauthorized();
    }

    #[Group('pendiente')]
    public function test_el_token_de_un_medico_desactivado_no_entra_al_mcp_emr(): void
    {
        $this->pendiente();

        $u = $this->usuario('Médico');
        $token = $u->createToken('prueba')->plainTextToken;
        $u->forceFill(['is_active' => false])->save();

        $this->withToken($token)->postJson('/mcp/emr', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'prueba', 'version' => '1']],
        ])->assertUnauthorized();
    }

    #[Group('pendiente')]
    public function test_el_token_de_un_paciente_desactivado_no_entra_a_la_app(): void
    {
        $this->pendiente();

        $u = $this->usuario('Paciente');
        Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $u->id, 'email' => $u->email]);
        $token = $u->createToken('app-paciente')->plainTextToken;
        $u->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/patient/me')->assertUnauthorized();
    }
}
