<?php

namespace Tests\Feature\Clinical;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * El lápiz «Editar» del listado de pacientes mandaba vacíos los campos que la fila no trae y el servidor los ponía
 * en NULL (2026-11-09). El diálogo ya solo manda lo que cambió; esto fija el contrato del servidor: un campo que no
 * viene en el request no se toca, y uno que viene vacío sí se borra (borrado intencional).
 */
class PatientPartialUpdateTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    private array $saved = [
        'home_phone' => '6144100000',
        'marital_status' => 'Casado',
        'blood_type' => 'O+',
        'occupation' => 'Ingeniero',
        'referred_by' => 'Dr. Ejemplo',
        'dependency' => 'Particular',
        'address_street' => 'Calle Falsa',
        'address_ext_number' => '123',
        'address_int_number' => 'B',
        'address_neighborhood' => 'Centro',
        'address_postal_code' => '31000',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();

        $stateId = DB::table('mx_states')->insertGetId(['inegi_code' => '08', 'name' => 'Chihuahua', 'curp_code' => 'CH']);
        $this->saved += ['birth_state_id' => $stateId, 'address_state_id' => $stateId];
        $this->patient->forceFill($this->saved + ['email' => 'antes@example.com', 'mobile_phone' => '6141111111'])->save();
    }

    private function updatePatient(array $payload)
    {
        return $this->actingAs($this->doctor)->put("/v2/patients/{$this->patient->id}", $payload + [
            'first_name' => $this->patient->first_name,
            'paternal_last_name' => $this->patient->paternal_last_name,
            'sex' => $this->patient->sex,
        ]);
    }

    public function test_un_put_parcial_no_borra_domicilio_tipo_de_sangre_ni_demas_campos_ausentes(): void
    {
        $this->updatePatient(['email' => 'nuevo@example.com', 'mobile_phone' => '6142222222'])->assertSessionHasNoErrors();

        $patient = $this->patient->fresh();
        $this->assertSame('nuevo@example.com', $patient->email);
        $this->assertSame('6142222222', $patient->mobile_phone);
        foreach ($this->saved as $field => $value) {
            $this->assertEquals($value, $patient->{$field}, "Se borró {$field}");
        }
    }

    public function test_un_campo_enviado_vacio_si_se_borra(): void
    {
        $this->updatePatient(['home_phone' => '', 'blood_type' => ''])->assertSessionHasNoErrors();

        $patient = $this->patient->fresh();
        $this->assertNull($patient->home_phone);
        $this->assertNull($patient->blood_type);
        $this->assertSame('Calle Falsa', $patient->address_street);
    }
}
