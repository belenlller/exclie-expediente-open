<?php

namespace Tests\Feature\Clinical;

use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\MedicalTemplate;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cruce de normas del 28-nov-2026, punto A5: el tramadol pasó a la fracción III del art. 245 LGS (DOF 15-ene-2026,
 * vigente desde el 14-jul-2026). Decisión de producto: receta simple con cédula, surtible hasta tres veces (comunicado
 * de COFEPRIS). La receta impresa lo dice; antes la hoja del grupo III no decía nada del grupo ni de la sustancia.
 */
class RecetaTramadolTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private Consultation $consultation;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create([
            'current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true,
            'professional_license' => '1234567',
        ]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($org->id);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $this->doctor->id]);
        $patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $doctorRow = Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $this->doctor->id]);
        $this->consultation = Consultation::factory()->create([
            'organization_id' => $org->id, 'patient_id' => $patient->id, 'doctor_id' => $doctorRow->id, 'created_by_user_id' => $this->doctor->id,
        ]);
    }

    private function receta(string $medication, ?string $group): void
    {
        ConsultationPrescription::create([
            'consultation_id' => $this->consultation->id, 'medication' => $medication, 'controlled_group' => $group,
            'dosage' => '1 tableta', 'frequency' => 'Cada 8 horas', 'duration' => '5 días', 'route' => 'Oral',
        ]);
    }

    /** Imprime la receta con DomPDF espiado y devuelve el HTML que se habría convertido en PDF. */
    private function htmlImpreso(): string
    {
        $captured = new \stdClass;
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->andReturnSelf();
        $pdf->shouldReceive('stream')->andReturn(response('%PDF-1.4 mock', 200, ['Content-Type' => 'application/pdf']));
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function (string $view, array $data) use ($captured, $pdf) {
            $captured->view = $view;
            $captured->data = $data;

            return $pdf;
        });

        $this->actingAs($this->doctor)->get(route('clinical.consultations.print-prescription', $this->consultation))->assertOk();

        return $captured->view === 'clinical.pdf.prescription_legacy'
            ? (string) $captured->data['html']
            : view($captured->view, $captured->data)->render();
    }

    public function test_la_hoja_del_grupo_iii_con_tramadol_dice_su_regla_y_lleva_la_cedula(): void
    {
        $this->receta('Tramadol/Paracetamol 37.5/325 mg tabletas', 'III');

        $html = $this->htmlImpreso();

        $this->assertStringContainsString('Medicamento controlado (reforma a la Ley General de Salud, DOF 15-ene-2026).', $html);
        $this->assertStringContainsString('Tramadol: psicotrópico de la fracción III del artículo 245 de la Ley General de Salud desde el 14 de julio de 2026', $html);
        $this->assertStringContainsString('se puede surtir hasta tres veces', $html);
        $this->assertStringContainsString('comunicado de COFEPRIS al sector regulado', $html);
        $this->assertStringContainsString('Céd. Prof: 1234567', $html);
        $this->assertStringNotContainsString('Falta la cédula profesional', $html);
    }

    public function test_sin_cedula_la_hoja_lo_advierte(): void
    {
        $this->doctor->forceFill(['professional_license' => null])->save();
        $this->receta('Tramadol 50 mg cápsulas', 'III');

        $this->assertStringContainsString('Falta la cédula profesional del médico', $this->htmlImpreso());
    }

    public function test_si_el_medico_lo_dejo_como_no_controlado_no_se_le_cambia_el_impreso(): void
    {
        $this->receta('Tramadol 50 mg cápsulas', null);

        $html = $this->htmlImpreso();

        $this->assertStringNotContainsString('Medicamento controlado', $html);
        $this->assertStringNotContainsString('fracción III del artículo 245', $html);
    }

    public function test_la_receta_con_membrete_heredado_tambien_lleva_la_leyenda(): void
    {
        $this->doctor->forceFill(['legacy_id' => 12])->save();
        MedicalTemplate::create([
            'user_id' => $this->doctor->id, 'name' => 'Membrete v1', 'type' => 'Otro', 'legacy_tipo' => 1,
            'content' => '<div>NOMBRE DEL PACIENTE / FECHA DE LA RECETA<br>INDICACIONES Y MEDICAMENTOS</div>',
        ]);
        $this->receta('TRAMADOL 100 MG', 'III');

        $html = $this->htmlImpreso();

        $this->assertStringContainsString('Medicamento controlado (reforma', $html);
        $this->assertStringContainsString('Tramadol: psicotrópico de la fracción III', $html);
    }
}
