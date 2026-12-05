<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cubre el bug de búsqueda multi-token en pacientes.
 *
 * Antes: LIKE '%X%' con el query completo → "ejemplar morales" no matcheaba
 * porque ningún campo contenía la frase entera.
 *
 * Ahora: cada token debe aparecer en al menos un campo (AND entre tokens,
 * OR entre campos), accent/case insensitive via collation utf8mb4_unicode_ci,
 * teléfono normalizado a sólo dígitos.
 */
class PatientSearchTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $doctorA;

    private User $doctorB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();

        $this->organization = Organization::create([
            'name' => 'Test Org',
            'slug' => 'test-org',
            'status' => 'active',
        ]);

        $this->doctorA = User::factory()->create([
            'name' => 'Doctor A',
            'email' => 'a@test.com',
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $this->organization->id,
        ]);
        $this->doctorA->assignRole('Médico');

        $this->doctorB = User::factory()->create([
            'name' => 'Doctor B',
            'email' => 'b@test.com',
            'is_onboarding_complete' => true,
            'is_active' => true,
            'current_organization_id' => $this->organization->id,
        ]);
        $this->doctorB->assignRole('Médico');
    }

    private function seedRoles(): void
    {
        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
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

    public function test_multi_token_matches_apellidos_separados(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'José Juan Florencio Constancio',
            'paternal_last_name' => 'Ejemplar',
            'maternal_last_name' => 'Morales',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('ejemplar morales')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_orden_invertido_de_tokens_da_mismo_resultado(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'Ana',
            'paternal_last_name' => 'Ejemplar',
            'maternal_last_name' => 'Morales',
        ]);

        $this->actingAs($this->doctorA);

        $forward = Patient::visibleTo($this->doctorA)->searchTokens('ejemplar morales')->pluck('id');
        $reverse = Patient::visibleTo($this->doctorA)->searchTokens('morales ejemplar')->pluck('id');

        $this->assertEquals($forward->sort()->values()->all(), $reverse->sort()->values()->all());
        $this->assertContains($patient->id, $forward->all());
    }

    public function test_case_insensitive(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'José Juan',
            'paternal_last_name' => 'Ejemplar',
            'maternal_last_name' => 'Morales',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('JOSE JUAN')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_busqueda_con_acento_encuentra_sin_acento(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'Jose',
            'paternal_last_name' => 'Garcia',
            'maternal_last_name' => 'Lopez',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('josé garcía')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_busqueda_sin_acento_encuentra_con_acento(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'José',
            'paternal_last_name' => 'García',
            'maternal_last_name' => 'López',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('jose garcia')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_curp_parcial(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'María',
            'paternal_last_name' => 'Morales',
            'maternal_last_name' => 'López',
            'curp' => 'MOLO480415MCHRPS01',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('MOLO48')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_telefono_con_formato_humano(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'Roberto',
            'paternal_last_name' => 'Pérez',
            'maternal_last_name' => 'García',
            'mobile_phone' => '6144119716',
        ]);

        $this->actingAs($this->doctorA);

        // Usuario escribe el teléfono con paréntesis y espacios
        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('(614)411-9716')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_telefono_solo_digitos(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'Roberto',
            'paternal_last_name' => 'Pérez',
            'maternal_last_name' => 'García',
            'mobile_phone' => '614 411 9716',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('6144119716')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_email_parcial(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'Test',
            'paternal_last_name' => 'User',
            'email' => 'paciente@prodigy.net.mx',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('@prodigy')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_tres_tokens_todos_presentes(): void
    {
        $patient = $this->makePatientFor($this->doctorA, [
            'first_name' => 'José Juan',
            'paternal_last_name' => 'Ejemplar',
            'maternal_last_name' => 'Morales',
        ]);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('jose ejemplar morales')
            ->pluck('id')
            ->toArray();

        $this->assertContains($patient->id, $found);
    }

    public function test_token_inexistente_combinado_con_valido_devuelve_cero(): void
    {
        $this->makePatientFor($this->doctorA, [
            'first_name' => 'Pedro',
            'paternal_last_name' => 'Ejemplar',
            'maternal_last_name' => 'García',
        ]);

        $this->actingAs($this->doctorA);

        // "ejemplar" matchea, "xyz" no → AND entre tokens → 0 resultados
        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('ejemplar xyz')
            ->pluck('id')
            ->toArray();

        $this->assertCount(0, $found);
    }

    public function test_scope_respetado_doctor_a_no_ve_paciente_de_doctor_b(): void
    {
        $patientOfB = $this->makePatientFor($this->doctorB, [
            'first_name' => 'Confidencial',
            'paternal_last_name' => 'Ejemplar',
            'maternal_last_name' => 'Morales',
        ]);

        $this->actingAs($this->doctorA);

        // Doctor A busca el nombre exacto del paciente de B → no debe verlo
        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('ejemplar morales')
            ->pluck('id')
            ->toArray();

        $this->assertNotContains($patientOfB->id, $found);
    }

    public function test_token_de_un_caracter_se_descarta(): void
    {
        $matching = $this->makePatientFor($this->doctorA, [
            'first_name' => 'Ana',
            'paternal_last_name' => 'Ejemplar',
            'maternal_last_name' => 'Morales',
        ]);

        $this->actingAs($this->doctorA);

        // "a" debe ser ignorado, sólo "ejemplar" cuenta como token
        $found = Patient::visibleTo($this->doctorA)
            ->searchTokens('a ejemplar')
            ->pluck('id')
            ->toArray();

        $this->assertContains($matching->id, $found);
    }

    public function test_busqueda_vacia_no_aplica_filtro(): void
    {
        $a = $this->makePatientFor($this->doctorA, ['paternal_last_name' => 'Uno']);
        $b = $this->makePatientFor($this->doctorA, ['paternal_last_name' => 'Dos']);

        $this->actingAs($this->doctorA);

        $found = Patient::visibleTo($this->doctorA)->searchTokens('')->pluck('id')->toArray();

        $this->assertContains($a->id, $found);
        $this->assertContains($b->id, $found);
    }

    public function test_buscador_global_encuentra_por_id_interno(): void
    {
        $patient = $this->makePatientFor($this->doctorA, ['first_name' => 'Porid']);

        $ids = collect($this->actingAs($this->doctorA)
            ->getJson('/api/patients/search?query='.$patient->id)
            ->assertOk()
            ->json())->pluck('id');

        $this->assertSame($patient->id, $ids->first());
    }

    public function test_buscador_global_por_id_no_revela_paciente_ajeno(): void
    {
        $patientOfB = $this->makePatientFor($this->doctorB);

        $ids = collect($this->actingAs($this->doctorA)
            ->getJson('/api/patients/search?query='.$patientOfB->id)
            ->assertOk()
            ->json())->pluck('id');

        $this->assertNotContains($patientOfB->id, $ids);
    }

    public function test_tokenize_descarta_chars_cortos_y_normaliza_whitespace(): void
    {
        $tokens = Patient::tokenizeSearch('  Ejemplar   a  Morales ');

        $this->assertSame(['Ejemplar', 'Morales'], $tokens);
    }
}
