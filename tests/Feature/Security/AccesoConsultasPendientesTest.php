<?php

namespace Tests\Feature\Security;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;

/**
 * H14 (verificación de acceso a consultas, 2026-11-28): la lista de consultas pendientes de aprobar no filtraba por
 * establecimiento ni, para quien no tiene registro Doctor, por titular. Misma regla que H11: cada médico ve las que le
 * toca aprobar a él; Super Admin, las de su establecimiento.
 */
class AccesoConsultasPendientesTest extends AccesoConsultasTestCase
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

    public function test_h14_la_lista_de_pendientes_no_muestra_a_b_las_del_titular_ajeno(): void
    {
        $this->actingAs($this->medicoB)
            ->get(route('v2.consultations.pending-approval'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('pendingConsultations.data', 0));
    }

    public function test_h14_la_lista_de_pendientes_no_cruza_establecimientos(): void
    {
        $doctorZ = Doctor::factory()->create(['organization_id' => $this->orgZ->id, 'user_id' => $this->medicoZ->id]);
        $pacienteZ = Patient::factory()->create(['organization_id' => $this->orgZ->id, 'created_by_user_id' => $this->medicoZ->id]);
        $enfermeraZ = $this->usuario('enfermera-z', 'Enfermería', $this->orgZ);
        $this->nuevaConsulta($enfermeraZ, $doctorZ, ['created_by' => $enfermeraZ->id, 'is_approved' => false], $pacienteZ);

        $superA = $this->usuario('super-a', 'Super Admin', $this->orgA);
        $superA->givePermissionTo('aprobar consulta enfermeria');

        $this->actingAs($superA)
            ->get(route('v2.consultations.pending-approval'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pendingConsultations.data', 1)
                ->where('pendingConsultations.data.0.id', $this->consulta->id));
    }

    public function test_h14_el_titular_ve_su_pendiente(): void
    {
        $this->actingAs($this->medicaA)
            ->get(route('v2.consultations.pending-approval'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('pendingConsultations.data', 1)
                ->where('pendingConsultations.data.0.id', $this->consulta->id));
    }
}
