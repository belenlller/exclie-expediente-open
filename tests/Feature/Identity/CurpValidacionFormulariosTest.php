<?php

namespace Tests\Feature\Identity;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Cruce de normas del 28-nov-2026, punto A6: la CURP del paciente rechazaba la X de sexo y no revisaba el dígito
 * verificador. Una sola validación (CurpValidator) para el alta del médico, el cuestionario del portal y el
 * onboarding del médico; sigue siendo opcional. Claves ficticias, con dígito calculado por el algoritmo.
 */
class CurpValidacionFormulariosTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    private const CON_X = 'XAXX100707XCHXXX04';

    private const VALIDA = 'XAXX100707HCHXXX00';

    private const DIGITO_MALO = 'XAXX100707HCHXXX09';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
    }

    private function altaPaciente(array $extra)
    {
        return $this->actingAs($this->doctor)->post('/v2/patients', $extra + [
            'first_name' => 'Ficticio',
            'paternal_last_name' => 'Prueba',
            'sex' => 'M',
        ]);
    }

    public function test_el_alta_acepta_una_curp_con_x_en_sexo_y_la_guarda_normalizada(): void
    {
        $this->altaPaciente(['curp' => ' '.strtolower(self::CON_X).' '])->assertSessionHasNoErrors();

        $this->assertTrue(Patient::withoutGlobalScopes()->where('curp', self::CON_X)->exists());
    }

    public function test_el_alta_rechaza_un_digito_verificador_que_no_corresponde(): void
    {
        $this->altaPaciente(['curp' => self::DIGITO_MALO])->assertSessionHasErrors('curp');

        $this->assertFalse(Patient::withoutGlobalScopes()->where('curp', self::DIGITO_MALO)->exists());
    }

    /**
     * Revisión del 28-nov-2026: la pantalla de alta (Patients/Index.vue, generateCurpDraft) llena la CURP con las 16
     * posiciones y «00» en cuanto hay nombre, apellidos, sexo, fecha y estado. Ese borrador se guarda «por confirmar».
     */
    public function test_el_alta_con_el_borrador_que_arma_la_pantalla_no_se_bloquea(): void
    {
        $estado = \App\Models\MxState::query()->where('curp_code', 'DF')->first()
            ?? \App\Models\MxState::query()->create(['name' => 'Ciudad de México', 'curp_code' => 'DF', 'inegi_code' => '09']);

        $this->altaPaciente([
            'first_name' => 'Prueba', 'paternal_last_name' => 'Ficticio', 'maternal_last_name' => 'Demo',
            'birth_date' => '1990-01-01', 'birth_state_id' => $estado->id, 'curp' => 'FIDP900101HDFCMR00',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Patient::withoutGlobalScopes()->where('curp', 'FIDP900101HDFCMR00')->exists());
    }

    public function test_el_alta_con_el_borrador_nuevo_xx_no_se_bloquea(): void
    {
        $this->altaPaciente(['curp' => 'fidp900101hdfcmrxx'])->assertSessionHasNoErrors();

        $this->assertTrue(Patient::withoutGlobalScopes()->where('curp', 'FIDP900101HDFCMRXX')->exists());
    }

    /** La pantalla de alta arma el borrador con el sufijo que nunca cierra una CURP válida, no con «00». */
    public function test_la_pantalla_de_alta_arma_el_borrador_con_xx(): void
    {
        $vista = (string) file_get_contents(resource_path('js/Pages/V2/Patients/Index.vue'));

        $this->assertStringContainsString("import { SUFIJO_BORRADOR } from '@/Utils/curp';", $vista);
        $this->assertStringContainsString('${firstNameConsonant}${SUFIJO_BORRADOR}`', $vista);
        $this->assertStringNotContainsString('${firstNameConsonant}00`', $vista);
        $this->assertStringContainsString("export const SUFIJO_BORRADOR = 'XX'", (string) file_get_contents(resource_path('js/Utils/curp.js')));
    }

    public function test_un_borrador_mal_armado_si_se_rechaza(): void
    {
        // 30 de febrero: ni CURP completa ni borrador.
        $this->altaPaciente(['curp' => 'XAXX050230HNEXXX00'])->assertSessionHasErrors('curp');
    }

    public function test_editar_un_paciente_con_borrador_guardado_no_bloquea(): void
    {
        $this->patient->forceFill(['curp' => 'FIDP900101HDFCMR00'])->save();
        $base = [
            'first_name' => $this->patient->first_name,
            'paternal_last_name' => $this->patient->paternal_last_name,
            'sex' => $this->patient->sex,
        ];

        $this->actingAs($this->doctor)->put("/v2/patients/{$this->patient->id}", $base + [
            'curp' => 'FIDP900101HDFCMR00', 'mobile_phone' => '6145556677',
        ])->assertSessionHasNoErrors();
        $this->assertSame('6145556677', $this->patient->fresh()->mobile_phone);

        // Al completarla, la CURP entera sí se valida.
        $this->actingAs($this->doctor)->put("/v2/patients/{$this->patient->id}", $base + ['curp' => self::DIGITO_MALO])
            ->assertSessionHasErrors('curp');
        $this->actingAs($this->doctor)->put("/v2/patients/{$this->patient->id}", $base + ['curp' => self::VALIDA])
            ->assertSessionHasNoErrors();
    }

    public function test_la_curp_sigue_siendo_opcional(): void
    {
        $this->altaPaciente(['curp' => ''])->assertSessionHasNoErrors();
    }

    public function test_editar_con_la_misma_curp_guardada_antes_de_la_regla_no_bloquea_el_resto(): void
    {
        // Una clave capturada con la validación vieja (dígito equivocado) no impide corregir el teléfono.
        $this->patient->forceFill(['curp' => self::DIGITO_MALO])->save();
        $base = [
            'first_name' => $this->patient->first_name,
            'paternal_last_name' => $this->patient->paternal_last_name,
            'sex' => $this->patient->sex,
        ];

        $this->actingAs($this->doctor)->put("/v2/patients/{$this->patient->id}", $base + [
            'curp' => self::DIGITO_MALO, 'mobile_phone' => '6143334455',
        ])->assertSessionHasNoErrors();
        $this->assertSame('6143334455', $this->patient->fresh()->mobile_phone);

        // Pero cambiarla por otra mal formada sí se rechaza.
        $this->actingAs($this->doctor)->put("/v2/patients/{$this->patient->id}", $base + [
            'curp' => 'XAXX050505HNEXXX09',
        ])->assertSessionHasErrors('curp');
    }

    public function test_el_cuestionario_del_portal_usa_la_misma_validacion(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Role::findOrCreate('Paciente', 'web');
        Organization::create(['name' => 'Clínica grande', 'slug' => 'clinica-grande-curp', 'status' => 'active']);
        $this->post('/register', [
            'perfil' => 'paciente', 'name' => 'Paciente Ficticia', 'email' => 'curp-portal@example.com',
            'password' => 'password', 'password_confirmation' => 'password', 'acepta_aviso' => '1',
        ]);
        $user = User::where('email', 'curp-portal@example.com')->firstOrFail();
        $datos = [
            'first_name' => 'Paciente', 'paternal_last_name' => 'Ficticia', 'birth_date' => '1910-07-07', 'sex' => 'F',
            'mobile_phone' => '614 111 2233', 'blood_type' => 'O+', 'emergency_contact_name' => 'Contacto',
            'emergency_phone' => '6140000000',
        ];

        $this->actingAs($user)->post('/v2/portal/historia-clinica/personales', $datos + ['curp' => self::DIGITO_MALO])
            ->assertSessionHasErrors('curp');

        $this->actingAs($user)->post('/v2/portal/historia-clinica/personales', $datos + ['curp' => self::CON_X])
            ->assertSessionHasNoErrors();
        $this->assertSame(self::CON_X, Patient::withoutGlobalScopes()->where('user_id', $user->id)->value('curp'));
    }

    public function test_el_onboarding_del_medico_revisa_el_digito_verificador(): void
    {
        $user = User::factory()->create(['current_organization_id' => null, 'is_onboarding_complete' => false, 'is_active' => true]);
        $datos = ['specialty' => 'Medicina General', 'professional_license' => '1234567', 'institution' => 'Ficticia'];

        $this->actingAs($user)->post('/v2/onboarding', $datos + ['curp' => self::DIGITO_MALO])->assertSessionHasErrors('curp');
        $this->assertFalse((bool) $user->fresh()->is_onboarding_complete);

        $this->actingAs($user)->post('/v2/onboarding', $datos + ['curp' => self::VALIDA])->assertSessionHasNoErrors();
    }
}
