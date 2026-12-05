<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23: el token del microservicio de voz (/api/voice/internal-token) es para el personal
 * clínico que dicta una consulta; un paciente con sesión ya no lo recibe.
 */
class TokenDeVozSoloClinicoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null', 'services.exclie_voice.jwt_secret' => 'secreto-solo-de-prueba-para-jwt-de-voz-0123456789']);
        foreach (['Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['email' => uniqid('t').'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    public function test_un_paciente_no_recibe_token_de_voz(): void
    {
        $this->actingAs($this->usuario('Paciente'))->getJson(route('api.voice.internal-token'))
            ->assertForbidden()->assertJsonMissing(['token']);
    }

    public function test_el_medico_sigue_recibiendo_su_token(): void
    {
        $this->actingAs($this->usuario('Médico'))->getJson(route('api.voice.internal-token'))
            ->assertOk()->assertJsonStructure(['token', 'expires_in']);
    }

    // La pantalla de dictado pide el token con Accept: application/json y, ante un 401, dice que la sesión expiró
    // (2026-11-25). Sin ese encabezado la respuesta sería la página de login y el dictado no sabría qué pasó.
    public function test_sin_sesion_el_token_responde_401_en_json_y_sin_token(): void
    {
        $this->getJson(route('api.voice.internal-token'))
            ->assertUnauthorized()->assertJsonMissing(['token']);
    }
}
