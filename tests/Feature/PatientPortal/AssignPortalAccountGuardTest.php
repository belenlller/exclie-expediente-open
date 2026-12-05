<?php

namespace Tests\Feature\PatientPortal;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * «Asignar cuenta y enviar por WhatsApp» (PatientController::assignAccount) reutiliza la cuenta que ya tenga el
 * correo del expediente: le cambia la contraseña y devuelve un enlace de activación a quien pulsó el botón.
 * Sin estas guardas, capturar en un expediente el correo de un médico o de otro paciente bastaba para quedarse
 * con esa cuenta (2026-11-09).
 */
class AssignPortalAccountGuardTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        Role::findOrCreate('Paciente', 'web');
        Role::findOrCreate('Super Admin', 'web');
    }

    private function assign(Patient $patient)
    {
        return $this->actingAs($this->doctor)->postJson("/clinical/patients/{$patient->id}/assign-account");
    }

    public function test_no_reutiliza_la_cuenta_de_un_usuario_del_personal(): void
    {
        $admin = User::factory()->create(['email' => 'admin.prueba@example.com', 'password' => Hash::make('Clave-Original-1!')]);
        $admin->assignRole('Super Admin');
        $this->patient->forceFill(['mobile_phone' => '6141234567', 'email' => 'admin.prueba@example.com'])->save();

        $this->assign($this->patient)->assertStatus(422)->assertJsonMissingPath('credentials');

        $admin->refresh();
        $this->assertTrue(Hash::check('Clave-Original-1!', $admin->password));
        $this->assertFalse($admin->hasRole('Paciente'));
        $this->assertNull($this->patient->fresh()->user_id);
    }

    public function test_no_entrega_la_cuenta_de_portal_de_un_paciente_de_otra_organizacion(): void
    {
        $otraOrg = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $ajeno = Patient::factory()->create(['organization_id' => $otraOrg->id]);
        $cuenta = User::factory()->create(['email' => 'familia@example.com', 'password' => Hash::make('Clave-Familia-1!')]);
        $cuenta->assignRole('Paciente');
        $ajeno->forceFill(['user_id' => $cuenta->id])->save();

        $this->patient->forceFill(['mobile_phone' => '6141234567', 'email' => 'familia@example.com'])->save();

        $this->assign($this->patient)->assertStatus(422)->assertJsonMissingPath('credentials');
        $this->assertTrue(Hash::check('Clave-Familia-1!', $cuenta->fresh()->password));
        $this->assertNull($this->patient->fresh()->user_id);
    }

    public function test_sigue_reutilizando_la_cuenta_familiar_de_pacientes_que_el_medico_ve(): void
    {
        $hermano = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $hermano->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $cuenta = User::factory()->create(['email' => 'mama@example.com']);
        $cuenta->assignRole('Paciente');
        $hermano->forceFill(['user_id' => $cuenta->id])->save();

        $this->patient->forceFill(['mobile_phone' => '6141234567', 'email' => 'mama@example.com'])->save();

        $this->assign($this->patient)->assertOk()->assertJsonPath('credentials.email', 'mama@example.com');
        $this->assertSame($cuenta->id, $this->patient->fresh()->user_id);
    }

    public function test_correo_libre_crea_la_cuenta_de_paciente_ligada_al_expediente(): void
    {
        $this->patient->forceFill(['mobile_phone' => '6141234567', 'email' => 'nuevo.paciente@example.com', 'curp' => null])->save();

        $this->assign($this->patient)->assertOk()->assertJsonPath('credentials.email', 'nuevo.paciente@example.com');

        $user = User::where('email', 'nuevo.paciente@example.com')->firstOrFail();
        $this->assertTrue($user->hasRole('Paciente'));
        $this->assertSame($user->id, $this->patient->fresh()->user_id);
    }
}
