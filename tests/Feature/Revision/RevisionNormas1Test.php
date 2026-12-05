<?php

namespace Tests\Feature\Revision;

use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PrescriptionTemplate;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Clinical\Quality\QualityTestContext;
use Tests\TestCase;

/**
 * Revisión independiente de prog/normas-1 (Auditoría, 28-nov-2026). Datos ficticios. Cada prueba afirma el
 * comportamiento que había antes de la rama: si falla en la rama, documenta un cambio o un defecto. Se suman a la
 * rama tal como las escribió el revisor (pasan en 61e7fa60 y fallaban en 4ebfa45b).
 */
class RevisionNormas1Test extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
    }

    /**
     * Patients/Index.vue:391-447 llena la CURP con un borrador que termina en «00» en cuanto hay nombre, apellido,
     * sexo, fecha y estado de nacimiento. Esto es lo que manda el diálogo «Nuevo paciente» sin que nadie teclee CURP.
     */
    public function test_alta_con_el_borrador_de_curp_que_llena_la_pantalla_no_se_bloquea(): void
    {
        $estado = \App\Models\MxState::query()->where('curp_code', 'DF')->first()
            ?? \App\Models\MxState::query()->create(['name' => 'Ciudad de México', 'curp_code' => 'DF', 'inegi_code' => '09']);

        $this->actingAs($this->doctor)->post('/v2/patients', [
            'first_name' => 'Prueba',
            'paternal_last_name' => 'Ficticio',
            'maternal_last_name' => 'Demo',
            'sex' => 'M',
            'birth_date' => '1990-01-01',
            'birth_state_id' => $estado->id,
            'curp' => 'FIDP900101HDFCMR00', // borrador de Index.vue para estos datos ficticios
        ])->assertSessionHasNoErrors();
    }

    private function consultaConReceta(?string $licencia = '1234567'): array
    {
        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $doctor = User::factory()->create([
            'current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true,
            'professional_license' => $licencia,
        ]);
        $doctor->assignRole('Médico');
        $doctor->organizations()->attach($org->id);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $doctor->id]);
        $patient->doctors()->attach($doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $row = Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $doctor->id]);
        $consultation = Consultation::factory()->create([
            'organization_id' => $org->id, 'patient_id' => $patient->id, 'doctor_id' => $row->id, 'created_by_user_id' => $doctor->id,
        ]);

        return [$doctor, $consultation];
    }

    private function capturarPdf(): \stdClass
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

        return $captured;
    }

    /** Una receta del grupo II de antes de la rama (benzodiacepina, no es sustancia del transitorio). */
    public function test_receta_vieja_del_grupo_ii_se_imprime_igual_que_antes(): void
    {
        [$doctor, $consultation] = $this->consultaConReceta();
        ConsultationPrescription::create([
            'consultation_id' => $consultation->id, 'medication' => 'Clonazepam 2 mg tabletas', 'controlled_group' => 'II',
            'dosage' => '1 tableta', 'frequency' => 'Cada 24 horas', 'duration' => '30 días', 'route' => 'Oral',
        ]);
        $captured = $this->capturarPdf();

        $this->actingAs($doctor)->get(route('clinical.consultations.print-prescription', $consultation))->assertOk();

        $this->assertStringNotContainsString('Medicamento controlado', view($captured->view, $captured->data)->render());
    }

    /** Hoja pre-impresa con caja de medicamentos chica (100 pt, unos 7 renglones): una receta de tramadol. */
    public function test_hoja_preimpresa_chica_con_una_receta_de_tramadol_sale_en_una_sola_hoja(): void
    {
        [$doctor, $consultation] = $this->consultaConReceta();
        ConsultationPrescription::create([
            'consultation_id' => $consultation->id, 'medication' => 'Tramadol 50 mg cápsulas', 'controlled_group' => 'III',
            'dosage' => '1 cápsula', 'frequency' => 'Cada 8 horas', 'duration' => '5 días', 'route' => 'Oral',
        ]);
        $plantilla = PrescriptionTemplate::create([
            'user_id' => $doctor->id, 'type' => 'prescription', 'name' => 'Media carta', 'is_active' => true,
            'paper_preset' => 'half_letter_landscape', 'paper_width_pt' => 612, 'paper_height_pt' => 396,
            'layout_data' => [
                'patient_name' => ['x' => 82, 'y' => 118, 'width' => 300, 'fontSize' => 11],
                'prescriptions' => ['x' => 40, 'y' => 146, 'width' => 520, 'height' => 100, 'fontSize' => 11],
            ],
        ]);
        $captured = $this->capturarPdf();

        $this->actingAs($doctor)->get(route('clinical.consultations.print-prescription', ['consultation' => $consultation, 'template_id' => $plantilla->id]))->assertOk();

        $this->assertSame('clinical.pdf.overlay', $captured->view);
        $this->assertCount(1, $captured->data['pages']);
    }
    /** El selector de receta llama al grupo III «Benzodiacepinas / opioides menores» (PrescriptionManager.vue:125). */
    public function test_benzodiacepina_en_grupo_iii_no_dice_que_se_surte_tres_veces(): void
    {
        [$doctor, $consultation] = $this->consultaConReceta();
        ConsultationPrescription::create([
            'consultation_id' => $consultation->id, 'medication' => 'Clonazepam 2 mg tabletas', 'controlled_group' => 'III',
            'dosage' => '1 tableta', 'frequency' => 'Cada 24 horas', 'duration' => '30 días', 'route' => 'Oral',
        ]);
        $captured = $this->capturarPdf();

        $this->actingAs($doctor)->get(route('clinical.consultations.print-prescription', $consultation))->assertOk();

        $this->assertStringNotContainsString('hasta tres veces', view($captured->view, $captured->data)->render());
    }
}
