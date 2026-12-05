<?php

namespace Tests\Feature\Security;

use App\Models\User;

/**
 * H11 (verificación de acceso a consultas, 2026-11-28): cualquier usuario con el permiso «aprobar consulta enfermeria»
 * que viera la consulta capturada por enfermería la aprobaba a su nombre, sin ser el médico titular.
 */
class AccesoConsultasAprobacionTest extends AccesoConsultasTestCase
{
    private User $enfermera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enfermera = $this->usuario('enfermera-a', 'Enfermería', $this->orgA);
        $this->alEquipoDe($this->medicaA, $this->enfermera, $this->orgA);
        $this->consulta = $this->nuevaConsulta($this->enfermera, $this->doctorA, [
            'created_by' => $this->enfermera->id, 'is_approved' => false,
        ]);
    }

    public function test_h11_un_medico_que_no_es_el_titular_no_aprueba(): void
    {
        $this->actingAs($this->medicoB)->post(route('v2.consultations.approve', $this->consulta))->assertForbidden();
        $this->actingAs($this->medicoB)->post(route('clinical.consultations.approve', $this->consulta))->assertForbidden();

        $this->assertFalse((bool) $this->fresca()->is_approved);
        $this->assertNull($this->fresca()->approved_by);
    }

    public function test_h11_la_enfermera_que_la_capturo_no_se_la_aprueba(): void
    {
        $this->enfermera->givePermissionTo('aprobar consulta enfermeria');

        $this->actingAs($this->enfermera)->post(route('v2.consultations.approve', $this->consulta))->assertForbidden();

        $this->assertFalse((bool) $this->fresca()->is_approved);
    }

    public function test_h11_el_medico_titular_si_aprueba(): void
    {
        $this->actingAs($this->medicaA)
            ->post(route('v2.consultations.approve', $this->consulta), ['approval_notes' => 'Revisada'])
            ->assertRedirect(route('v2.consultations.show', $this->consulta));

        $fresca = $this->fresca();
        $this->assertTrue((bool) $fresca->is_approved);
        $this->assertSame($this->medicaA->id, (int) $fresca->approved_by);
    }
}
