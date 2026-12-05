<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * /imaging/token entregaba el token OAuth de la cuenta de servicio de Google (scope cloud-healthcare) a cualquier
 * usuario con sesión: acceso directo a todo el DICOM/FHIR Store. Retirado: 410 y nunca se pide el token.
 */
class HealthcareTokenRetiredTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_user_receives_the_google_service_account_token(): void
    {
        foreach (['Super Admin', 'Médico', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config([
            'services.google_healthcare.project_id' => 'proyecto-ficticio',
            'services.google_healthcare.dataset' => 'dataset-ficticio',
            'services.google_healthcare.dicom_store' => 'store-ficticio',
        ]);
        // Nada en el servicio arma ya un token para el navegador, y el endpoint no pide ninguno.
        $this->assertFalse(method_exists(GoogleHealthcareService::class, 'generateWebViewerToken'));
        $this->mock(GoogleHealthcareService::class, function ($m) {
            $m->shouldNotReceive('getAccessToken');
        });

        $org = Organization::create(['name' => 'Clínica Ficticia', 'slug' => 'clinica-ficticia', 'status' => 'active']);
        foreach (['Super Admin', 'Médico', 'Paciente'] as $role) {
            $user = User::factory()->create(['current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true]);
            $user->assignRole($role);
            $user->organizations()->attach($org->id);

            // ttl ya no existe como entrada: con o sin él, 410 y sin token.
            foreach (['/imaging/token', '/imaging/token?ttl=86400'] as $url) {
                $this->actingAs($user)->getJson($url)
                    ->assertStatus(410)
                    ->assertJsonMissingPath('token')
                    ->assertJsonPath('success', false);
            }
        }
    }
}
