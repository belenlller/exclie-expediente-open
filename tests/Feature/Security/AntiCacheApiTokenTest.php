<?php

namespace Tests\Feature\Security;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * SGSI A.8.12 / A.8.15 (M-005, anexo SGSI §«Pendiente de seguimiento» #5).
 *
 * El anti-caché de SecurityHeaders se gatea con `$request->user()`. La app
 * móvil del paciente entra por token Sanctum SIN cookie (`/api/patient/*`).
 * Estas pruebas fijan que esa superficie también sale con `no-store`, por la
 * vía real (token emitido por el login, cabecera Bearer, sin sesión).
 */
class AntiCacheApiTokenTest extends TestCase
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

    private function loginToken(): string
    {
        return $this->postJson('/api/patient/login', [
            'email' => $this->patientUser->email, 'password' => 'secreto123', 'device_name' => 'iPhone Test',
        ])->assertOk()->json('token');
    }

    private function assertNoStore(\Illuminate\Testing\TestResponse $res): void
    {
        $cc = strtolower((string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cc, "Cache-Control sin no-store: «{$cc}»");
        $this->assertStringContainsString('private', $cc);
    }

    public function test_api_por_token_bearer_sin_cookie_sale_con_no_store(): void
    {
        $token = $this->loginToken();

        // Fuera de la sesión web: el request solo trae el token.
        $this->app['auth']->forgetGuards();

        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/patient/me')
            ->assertOk();

        $this->assertNoStore($res);
    }

    public function test_expediente_por_token_sale_con_no_store(): void
    {
        $token = $this->loginToken();
        $this->app['auth']->forgetGuards();

        $res = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/patient/expediente');

        $this->assertContains($res->status(), [200, 404], 'el resumen del expediente respondió '.$res->status());
        $this->assertNoStore($res);
    }

    public function test_la_respuesta_del_login_que_trae_el_token_sale_con_no_store(): void
    {
        $res = $this->postJson('/api/patient/login', [
            'email' => $this->patientUser->email, 'password' => 'secreto123', 'device_name' => 'iPhone Test',
        ])->assertOk();

        $this->assertNotEmpty($res->json('token'));
        $this->assertNoStore($res);
    }
}
