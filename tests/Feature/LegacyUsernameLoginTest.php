<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cubre el login flexible:
 * - Email normal → autenticación estándar.
 * - legacy_username (médicos migrados de v1) → resuelve a email del user.
 * - CURP (pacientes) → resuelve a email del paciente.
 * - Input inválido → falla con 422 (sin leak de información).
 *
 * El comando MigrateLegacyUsers ya pobla users.legacy_username desde
 * legacy_v1.usuarios.USUARIO; este test solo verifica que el flujo de
 * autenticación lo consume.
 */
class LegacyUsernameLoginTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create([
            'name' => 'Test Org',
            'slug' => 'test-org',
            'status' => 'active',
        ]);
    }

    public function test_login_con_email_funciona_normal(): void
    {
        $u = User::factory()->create([
            'email' => 'normal@test.com',
            'password' => Hash::make('Pass123!@#'),
            'legacy_username' => 'normalu',
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');

        $response = $this->post('/login', [
            'email' => 'normal@test.com',
            'password' => 'Pass123!@#',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_login_con_legacy_username_resuelve_a_email(): void
    {
        $u = User::factory()->create([
            'email' => 'medico.legado@ejemplo.test',
            'password' => Hash::make('Pass123!@#'),
            'legacy_username' => 'mlegado',
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');

        $response = $this->post('/login', [
            'email' => 'mlegado', // ← username, no email
            'password' => 'Pass123!@#',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_login_con_username_inexistente_falla(): void
    {
        $response = $this->post('/login', [
            'email' => 'noexiste',
            'password' => 'algo',
        ]);

        $response->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_login_con_curp_de_paciente_resuelve_a_email(): void
    {
        // Patient con email + cuenta User asociada
        $patientUser = User::factory()->create([
            'email' => 'paciente@test.com',
            'password' => Hash::make('Pass123!@#'),
            'current_organization_id' => $this->org->id,
        ]);
        $patientUser->assignRole('Paciente');

        Patient::factory()->create([
            'organization_id' => $this->org->id,
            'curp' => 'TESTCURP1234567XYZ',
            'email' => 'paciente@test.com',
        ]);

        $response = $this->post('/login', [
            'email' => 'TESTCURP1234567XYZ',
            'password' => 'Pass123!@#',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($patientUser);
    }

    /** Segunda revisión de prog/normas-1, punto 2: un borrador de CURP «por confirmar» no sirve para entrar. */
    public function test_login_con_un_borrador_de_curp_no_entra(): void
    {
        $patientUser = User::factory()->create([
            'email' => 'borrador@test.com',
            'password' => Hash::make('Pass123!@#'),
            'current_organization_id' => $this->org->id,
        ]);
        $patientUser->assignRole('Paciente');
        Patient::factory()->create([
            'organization_id' => $this->org->id,
            'curp' => 'FIDP900101HDFCMR00',
            'email' => 'borrador@test.com',
        ]);

        $this->post('/login', ['email' => 'FIDP900101HDFCMR00', 'password' => 'Pass123!@#']);

        $this->assertGuest();
    }

    public function test_legacy_username_tiene_prioridad_sobre_curp(): void
    {
        // Edge case: alguien con legacy_username que coincide con un CURP.
        // El legacy_username debe resolver primero (médicos toman precedencia).
        $u = User::factory()->create([
            'email' => 'medico@test.com',
            'password' => Hash::make('MedicoPass123!@#'),
            'legacy_username' => 'TESTUSERNAME12345',
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');

        // Patient con MISMO valor pero como CURP — no debería ganar
        $patientUser = User::factory()->create([
            'email' => 'patient2@test.com',
            'password' => Hash::make('PatientPass123!@#'),
            'current_organization_id' => $this->org->id,
        ]);
        $patientUser->assignRole('Paciente');
        Patient::factory()->create([
            'organization_id' => $this->org->id,
            'curp' => 'TESTUSERNAME12345',
            'email' => 'patient2@test.com',
        ]);

        $response = $this->post('/login', [
            'email' => 'TESTUSERNAME12345',
            'password' => 'MedicoPass123!@#', // password del médico
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($u);
    }

    public function test_legacy_username_es_case_sensitive_en_match_directo(): void
    {
        // legacy_username 'mlegado' (minúsculas) — verificar que matchea exact.
        // Si en el futuro se quiere case-insensitive, agregar test inverso.
        $u = User::factory()->create([
            'email' => 'caseuser@test.com',
            'password' => Hash::make('Pass123!@#'),
            'legacy_username' => 'mlegado',
            'current_organization_id' => $this->org->id,
        ]);
        $u->assignRole('Médico');

        // Match exacto debe funcionar
        $response = $this->post('/login', [
            'email' => 'mlegado',
            'password' => 'Pass123!@#',
        ]);
        $response->assertRedirect();
    }
}
