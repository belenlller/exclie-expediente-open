<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23: POST /patient-shares/{share}/accept (por id, sin token). Una invitación sin correo
 * (el paciente la mandó por teléfono) solo se acepta con su enlace; por id cualquier médico la tomaba, quedaba como
 * médico del acceso y recibía el token en «Compartidos conmigo». Datos ficticios.
 */
class InvitacionCompartidaPorIdTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $pacienteUser;

    private Patient $paciente;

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
        $titular = $this->usuario('Médico', 'titular@example.test');
        $this->pacienteUser = $this->usuario('Paciente', 'paciente@example.test');
        $this->paciente = Patient::factory()->create([
            'organization_id' => $this->org->id, 'created_by_user_id' => $titular->id, 'user_id' => $this->pacienteUser->id,
        ]);
        $this->paciente->doctors()->attach($titular->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function usuario(string $rol, string $email): User
    {
        $u = User::factory()->create(['email' => $email, 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $this->org->id]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    private function invitacion(?string $email, ?string $telefono = null): PatientShare
    {
        return PatientShare::create([
            'patient_id' => $this->paciente->id,
            'patient_user_id' => $this->pacienteUser->id,
            'doctor_email' => $email,
            'doctor_phone' => $telefono,
            'shared_categories' => [PatientShare::CATEGORY_DIAGNOSES],
            'status' => 'pending',
            'expires_at' => now()->addDays(10),
        ]);
    }

    public function test_una_invitacion_sin_correo_no_se_acepta_por_id(): void
    {
        $share = $this->invitacion(null, '5550000000');
        $intruso = $this->usuario('Médico', 'intruso@example.test');

        $this->actingAs($intruso)->post(route('patient-share.accept', $share->id))->assertForbidden();

        $share->refresh();
        $this->assertSame('pending', $share->status);
        $this->assertNull($share->doctor_id);
    }

    public function test_el_medico_invitado_por_correo_sigue_aceptando_desde_su_lista(): void
    {
        $share = $this->invitacion('invitado@example.test');
        $invitado = $this->usuario('Médico', 'invitado@example.test');

        $this->actingAs($invitado)->post(route('patient-share.accept', $share->id))->assertRedirect();

        $share->refresh();
        $this->assertSame('active', $share->status);
        $this->assertSame($invitado->id, $share->doctor_id);
    }

    public function test_la_invitacion_sin_correo_se_sigue_aceptando_con_su_enlace(): void
    {
        $share = $this->invitacion(null, '5550000000');
        $medico = $this->usuario('Médico', 'con-enlace@example.test');

        $this->actingAs($medico)->get('/patient-share/'.$share->share_token)->assertOk();

        $this->assertSame('active', $share->fresh()->status);
        $this->assertSame($medico->id, $share->fresh()->doctor_id);
    }
}
