<?php

namespace Tests\Feature\Clinical\Quality;

use App\Models\Consultation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Borrar una consulta exige motivo (deleted_reason) — NOM-004, auditoría calidad 2026-10-02.
 */
class DeleteConsultationReasonTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    private Consultation $consultation;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
        Role::findOrCreate('Super Admin', 'web');
        $this->doctor->assignRole('Super Admin');
        $this->consultation = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id]);
    }

    public function test_sin_motivo_no_se_borra(): void
    {
        $this->actingAs($this->doctor)->delete(route('v2.consultations.destroy', $this->consultation))
            ->assertSessionHasErrors('deleted_reason');

        $this->assertNotSoftDeleted($this->consultation);
    }

    public function test_con_motivo_se_borra_suave_con_motivo_y_autor(): void
    {
        $this->actingAs($this->doctor)->delete(route('v2.consultations.destroy', $this->consultation), ['deleted_reason' => 'Consulta duplicada por error'])
            ->assertRedirect(route('v2.consultations.index'));

        $this->assertSoftDeleted($this->consultation);
        $row = Consultation::withTrashed()->find($this->consultation->id);
        $this->assertSame('Consulta duplicada por error', $row->deleted_reason);
        $this->assertSame($this->doctor->id, (int) $row->deleted_by_user_id);
    }

    public function test_desde_el_expediente_tambien_exige_motivo(): void
    {
        $this->actingAs($this->doctor)->delete(route('v2.patients.consultations.destroy', [$this->patient, $this->consultation]))
            ->assertSessionHasErrors('deleted_reason');

        $this->actingAs($this->doctor)->delete(route('v2.patients.consultations.destroy', [$this->patient, $this->consultation]), ['deleted_reason' => 'Paciente equivocado'])
            ->assertRedirect();
        $this->assertSame('Paciente equivocado', Consultation::withTrashed()->find($this->consultation->id)->deleted_reason);
    }

    public function test_medico_sin_super_admin_no_puede_borrar(): void
    {
        $this->doctor->removeRole('Super Admin');

        $this->actingAs($this->doctor)->delete(route('v2.consultations.destroy', $this->consultation), ['deleted_reason' => 'Intento sin permiso'])
            ->assertForbidden();
        $this->assertNotSoftDeleted($this->consultation);
    }
}
