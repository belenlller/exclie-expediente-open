<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * M-003 (auditoría 2026-07-03): las acciones sensibles de Super Admin
 * (impersonate / stop-impersonate / reset de contraseña / force-logout)
 * deben quedar en la bitácora inmutable `audit_logs` con actor, objetivo,
 * acción y timestamp — no solo en laravel.log (NOM-024 6.6.1 trazabilidad
 * y no repudio; GIIS-A004).
 *
 * 2026-10-19: también alta de usuario, activar/desactivar, cambio de rol y
 * ajuste de créditos (acciones privilegiadas que antes no dejaban rastro).
 *
 * Blinda `AdminActionAuditLogger` + los call-sites de
 * App\Http\Controllers\Admin\UserController.
 */
class AdminActionAuditLogTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $superAdmin;

    private User $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();

        $this->organization = Organization::create([
            'name' => 'Test Org',
            'slug' => 'test-org',
            'status' => 'active',
        ]);

        $this->superAdmin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'sa@test.com',
            'current_organization_id' => $this->organization->id,
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole('Super Admin');

        $this->target = User::factory()->create([
            'name' => 'Doctor Target',
            'email' => 'target@test.com',
            'current_organization_id' => $this->organization->id,
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $this->target->assignRole('Médico');
    }

    public function test_impersonate_escribe_en_audit_logs_con_actor_explicito(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.users.impersonate', $this->target))
            ->assertRedirect('/v2/dashboard');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.impersonate',
            'actor_user_id' => $this->superAdmin->id,
            'entity_type' => 'User',
            'entity_id' => $this->target->id,
            'organization_id' => $this->organization->id,
        ]);

        // Garantía clave: el actor es el admin, NUNCA el objetivo — aunque
        // impersonate() reemplaza el usuario autenticado a mitad de la acción.
        $log = AuditLog::where('action', 'admin.impersonate')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->actor_user_id);
        $this->assertNotSame($this->target->id, $log->actor_user_id);
        $this->assertNotNull($log->created_at);
    }

    public function test_stop_impersonating_escribe_en_audit_logs(): void
    {
        // Primero impersonar (siembra impersonator_id en sesión), luego detener.
        $this->actingAs($this->superAdmin)
            ->post(route('admin.users.impersonate', $this->target));

        $this->post(route('admin.users.stop-impersonating'))
            ->assertRedirect('/v2/admin/users');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.stop_impersonating',
            'actor_user_id' => $this->superAdmin->id,
            'entity_id' => $this->target->id,
        ]);
    }

    public function test_reset_password_escribe_en_audit_logs_sin_filtrar_la_contrasena(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('admin.users.reset-password', $this->target));

        $response->assertOk();
        $tempPassword = $response->json('temporary_password');
        $this->assertNotEmpty($tempPassword);

        $log = AuditLog::where('action', 'admin.reset_password')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->actor_user_id);
        $this->assertSame($this->target->id, $log->entity_id);

        // La bitácora registra el hecho, JAMÁS la contraseña generada.
        $this->assertStringNotContainsStringIgnoringCase(
            $tempPassword,
            json_encode($log->context ?? [])
        );
    }

    public function test_force_logout_escribe_en_audit_logs(): void
    {
        // force_logout depende de Redis para barrer sesiones; si no hay Redis
        // en el entorno de test, se omite (el logging va después del barrido).
        try {
            Redis::connection()->ping();
        } catch (\Throwable $e) {
            $this->markTestSkipped('Redis no disponible en el entorno de test: '.$e->getMessage());
        }

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.users.force-logout', $this->target))
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'admin.force_logout',
            'actor_user_id' => $this->superAdmin->id,
            'entity_id' => $this->target->id,
        ]);
    }

    public function test_force_logout_escribe_en_audit_logs_con_redis_simulado(): void
    {
        // Variante sin dependencia de un Redis real: la conexión se simula con
        // un barrido vacío, así el call-site de la bitácora queda cubierto en
        // cualquier entorno (CI/headless sin redis-server).
        $connection = \Mockery::mock();
        $connection->shouldReceive('scan')->andReturn([]);
        Redis::shouldReceive('connection')->andReturn($connection);

        $this->actingAs($this->superAdmin)
            ->postJson(route('admin.users.force-logout', $this->target))
            ->assertOk()
            ->assertJson(['killed' => 0]);

        $log = AuditLog::where('action', 'admin.force_logout')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->actor_user_id);
        $this->assertSame($this->target->id, $log->entity_id);
        $this->assertSame(0, $log->context['sessions_killed'] ?? null);
    }

    public function test_toggle_status_escribe_en_audit_logs_con_estado_resultante(): void
    {
        $this->actingAs($this->superAdmin)
            ->patch(route('admin.users.toggle', $this->target))
            ->assertRedirect();

        $this->assertFalse((bool) $this->target->fresh()->is_active);

        $log = AuditLog::where('action', 'admin.toggle_status')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->actor_user_id);
        $this->assertSame($this->target->id, $log->entity_id);
        $this->assertFalse($log->context['is_active']);
    }

    public function test_update_role_escribe_en_audit_logs_rol_anterior_y_nuevo(): void
    {
        $this->actingAs($this->superAdmin)
            ->put(route('admin.users.role', $this->target), ['role' => 'Administrador'])
            ->assertRedirect();

        $this->assertTrue($this->target->fresh()->hasRole('Administrador'));

        $log = AuditLog::where('action', 'admin.update_role')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->actor_user_id);
        $this->assertSame($this->target->id, $log->entity_id);
        $this->assertSame(['Médico'], $log->context['from']);
        $this->assertSame('Administrador', $log->context['to']);
    }

    public function test_crear_usuario_escribe_en_audit_logs_sin_la_contrasena(): void
    {
        $this->actingAs($this->superAdmin)
            ->post(route('admin.users.store'), [
                'name' => 'Asistente Nueva',
                'email' => 'asistente.nueva@test.com',
                'password' => 'Secreta-12345',
                'role' => 'Asistente',
                'assigned_doctor_user_id' => $this->target->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $created = User::where('email', 'asistente.nueva@test.com')->firstOrFail();
        // El alta admin deja la cuenta verificada (antes se descartaba en silencio).
        $this->assertNotNull($created->email_verified_at);

        $log = AuditLog::where('action', 'admin.create_user')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->actor_user_id);
        $this->assertSame($created->id, $log->entity_id);
        $this->assertSame('Asistente', $log->context['role']);
        $this->assertSame($this->target->id, $log->context['assigned_doctor_user_id']);
        $this->assertStringNotContainsString('Secreta-12345', json_encode($log->context));
    }

    public function test_ajuste_de_creditos_escribe_en_audit_logs(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->postJson(route('admin.users.adjust-credits', $this->target), [
                'amount' => 50,
                'reason' => 'Cortesía de prueba',
            ])
            ->assertOk();

        $log = AuditLog::where('action', 'admin.adjust_credits')->firstOrFail();
        $this->assertSame($this->superAdmin->id, $log->actor_user_id);
        $this->assertSame($this->target->id, $log->entity_id);
        $this->assertEquals(50.0, $log->context['amount']);
        $this->assertSame($response->json('transaction.id'), $log->context['transaction_id']);
    }

    public function test_no_super_admin_no_genera_bitacora_ni_accede(): void
    {
        $intruso = User::factory()->create([
            'name' => 'Médico Curioso',
            'email' => 'intruso@test.com',
            'current_organization_id' => $this->organization->id,
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $intruso->assignRole('Médico');

        $this->actingAs($intruso)
            ->post(route('admin.users.impersonate', $this->target))
            ->assertForbidden();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    private function seedRoles(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'Asistente', 'Enfermería'] as $roleName) {
            Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }
    }
}
