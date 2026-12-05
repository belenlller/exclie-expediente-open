<?php

namespace Tests\Feature;

use App\Models\AiWallet;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Contratos del servidor que usa el marco nuevo de la interfaz (tema sereno, 28-nov-2026).
 *
 * - La búsqueda única de la barra superior lleva el término a la lista de pacientes en `search`, el mismo parámetro
 *   que lee PatientController@index (BusquedaPacientes.vue, función buscar()).
 * - Sus resultados rápidos salen de /api/patients/search y solo pueden traer pacientes visibles para quien busca.
 * - El menú del usuario muestra el saldo de créditos de IA de /api/v2/ai-credits/balance-quick: el del propio
 *   usuario, con la marca de negativo que antes era el indicador rojo de la barra.
 * - Un paciente no tiene la búsqueda en su barra y tampoco puede abrir la lista escribiendo la dirección.
 *
 * Datos ficticios.
 */
class BarraSuperiorBusquedaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $doctorA;

    private User $doctorB;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->organization = Organization::create([
            'name' => 'Establecimiento de prueba',
            'slug' => 'establecimiento-prueba',
            'status' => 'active',
        ]);

        $this->doctorA = $this->makeUser('medico-a@example.test', 'Médico');
        $this->doctorB = $this->makeUser('medico-b@example.test', 'Médico');
    }

    private function makeUser(string $email, string $role): User
    {
        $user = User::factory()->create([
            'name' => 'Usuario Ficticio',
            'email' => $email,
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $this->organization->id,
        ]);
        $user->assignRole($role);
        // Miembro del establecimiento: la puerta access-clinical lo exige (AppServiceProvider).
        $user->organizations()->attach($this->organization->id);

        return $user;
    }

    private function makePatientFor(User $doctor, array $attrs = []): Patient
    {
        $patient = Patient::factory()->create(array_merge([
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $doctor->id,
        ], $attrs));

        $patient->doctors()->attach($doctor->id, [
            'role' => 'owner',
            'access_granted_at' => now(),
        ]);

        return $patient;
    }

    public function test_enter_en_la_barra_lleva_el_termino_a_la_lista_en_el_parametro_search(): void
    {
        $this->actingAs($this->doctorA)
            ->get('/v2/patients?search='.urlencode('Zubiría Ortega'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Patients/Index')
                ->where('filters.search', 'Zubiría Ortega'));
    }

    public function test_la_ruta_que_arma_la_barra_es_la_que_lee_la_lista(): void
    {
        $url = route('v2.patients.index', ['search' => 'Ana & Luz']);

        $this->assertStringContainsString('/v2/patients?', $url);
        $this->assertSame('Ana & Luz', request()->create($url)->query('search'));
    }

    public function test_resultados_rapidos_solo_traen_pacientes_visibles_para_quien_busca(): void
    {
        $propio = $this->makePatientFor($this->doctorA, [
            'first_name' => 'Ana',
            'paternal_last_name' => 'Zubiría',
            'maternal_last_name' => 'Ortega',
        ]);
        $ajeno = $this->makePatientFor($this->doctorB, [
            'first_name' => 'Ana',
            'paternal_last_name' => 'Zubiría',
            'maternal_last_name' => 'Ortega',
        ]);

        $ids = collect(
            $this->actingAs($this->doctorA)
                ->getJson('/api/patients/search?query=Zubiria')
                ->assertOk()
                ->json()
        )->pluck('id')->all();

        $this->assertContains($propio->id, $ids);
        $this->assertNotContains($ajeno->id, $ids);
    }

    public function test_resultados_rapidos_no_buscan_con_menos_de_dos_letras(): void
    {
        $this->makePatientFor($this->doctorA, ['first_name' => 'Ana']);

        $this->actingAs($this->doctorA)
            ->getJson('/api/patients/search?query=A')
            ->assertOk()
            ->assertExactJson([]);
    }

    public function test_saldo_de_ia_del_menu_es_el_del_usuario_y_marca_el_negativo(): void
    {
        AiWallet::create(['user_id' => $this->doctorA->id, 'balance' => -864]);
        AiWallet::create(['user_id' => $this->doctorB->id, 'balance' => 1500]);

        $response = $this->actingAs($this->doctorA)
            ->getJson('/api/v2/ai-credits/balance-quick')
            ->assertOk();

        $this->assertEquals(-864.0, (float) $response->json('balance'));
        $this->assertTrue($response->json('is_negative'));
        $this->assertTrue($response->json('is_critical'));
        $this->assertTrue($response->json('has_wallet'));
    }

    /**
     * La marca roja del avatar solo sale con monedero (has_wallet). Sin monedero la respuesta conserva sus campos de
     * siempre (incluido is_critical), y has_wallet en falso evita que la vean quienes nunca han usado créditos.
     */
    public function test_saldo_de_ia_dice_si_el_usuario_tiene_monedero(): void
    {
        $this->actingAs($this->doctorA)
            ->getJson('/api/v2/ai-credits/balance-quick')
            ->assertOk()
            ->assertExactJson([
                'balance' => 0,
                'is_low' => true,
                'is_critical' => true,
                'is_negative' => false,
                'has_wallet' => false,
            ]);

        AiWallet::create(['user_id' => $this->doctorB->id, 'balance' => 1500]);

        $this->actingAs($this->doctorB)
            ->getJson('/api/v2/ai-credits/balance-quick')
            ->assertOk()
            ->assertJson([
                'is_low' => false,
                'is_critical' => false,
                'is_negative' => false,
                'has_wallet' => true,
            ]);
    }

    public function test_un_paciente_no_puede_abrir_la_lista_de_pacientes(): void
    {
        $paciente = $this->makeUser('paciente@example.test', 'Paciente');

        $this->actingAs($paciente)
            ->get('/v2/patients?search=Zubiria')
            ->assertForbidden();
    }
}
