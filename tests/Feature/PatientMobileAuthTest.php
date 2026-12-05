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
 * specs/01-auth de ExclieMovil: login Sanctum SOLO pacientes, me, logout
 * por-dispositivo, throttle.
 */
class PatientMobileAuthTest extends TestCase
{
    use RefreshDatabase;

    private User $patientUser;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente'] as $r) {
            Role::query()->firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        $org = Organization::create(['name' => 'O', 'slug' => 'o', 'status' => 'active']);
        $this->patientUser = User::factory()->create([
            'password' => bcrypt('secreto123'), 'is_active' => true, 'password_changed_at' => now(),
        ]);
        $this->patientUser->assignRole('Paciente');
        Patient::factory()->create(['organization_id' => $org->id, 'user_id' => $this->patientUser->id]);
    }

    public function test_login_paciente_devuelve_token_y_me_funciona(): void
    {
        $res = $this->postJson('/api/patient/login', [
            'email' => $this->patientUser->email, 'password' => 'secreto123', 'device_name' => 'iPhone Test',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

        $token = $res->json('token');
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/patient/me')->assertOk()
            ->assertJsonPath('user.email', $this->patientUser->email);
    }

    public function test_medico_no_puede_entrar_a_la_app(): void
    {
        $medico = User::factory()->create(['password' => bcrypt('secreto123'), 'is_active' => true]);
        $medico->assignRole('Médico');

        $this->postJson('/api/patient/login', [
            'email' => $medico->email, 'password' => 'secreto123', 'device_name' => 'iPhone',
        ])->assertStatus(403);
    }

    public function test_password_incorrecta_es_401_generico(): void
    {
        $this->postJson('/api/patient/login', [
            'email' => $this->patientUser->email, 'password' => 'mala', 'device_name' => 'iPhone',
        ])->assertStatus(401)->assertJson(['message' => 'Credenciales incorrectas.']);
    }

    public function test_logout_revoca_solo_el_token_actual(): void
    {
        $t1 = $this->postJson('/api/patient/login', ['email' => $this->patientUser->email, 'password' => 'secreto123', 'device_name' => 'iPhone'])->json('token');
        $t2 = $this->postJson('/api/patient/login', ['email' => $this->patientUser->email, 'password' => 'secreto123', 'device_name' => 'iPad'])->json('token');

        $this->withHeader('Authorization', 'Bearer '.$t1)->postJson('/api/patient/logout')->assertOk();

        // El guard cachea al usuario entre requests del MISMO test (en HTTP
        // real cada request re-valida el token): resetearlo para simular
        // requests independientes.
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->withHeader('Authorization', 'Bearer '.$t1)->getJson('/api/patient/me')->assertStatus(401);

        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->withHeader('Authorization', 'Bearer '.$t2)->getJson('/api/patient/me')->assertOk();
    }

    public function test_home_devuelve_datos_del_paciente(): void
    {
        $t = $this->postJson('/api/patient/login', ['email' => $this->patientUser->email, 'password' => 'secreto123', 'device_name' => 'iPhone'])->json('token');
        $this->withHeader('Authorization', 'Bearer '.$t)
            ->getJson('/api/patient/home')->assertOk()
            ->assertJsonStructure(['next_appointment', 'pending_questionnaires', 'patient' => ['id']]);
    }
}
