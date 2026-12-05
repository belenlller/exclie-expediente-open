<?php

namespace Tests\Feature\Clinical\Quality;

use App\Ai\Agents\ResidenteExpediente;
use App\Ai\Tools\PatientContextTool;
use App\Ai\Tools\PrescriptionDraftTool;
use App\Models\Consultation;
use App\Models\MedicalCatalog;
use App\Models\PatientAllergy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

/**
 * Regla 12: el Residente conoce el estado de alergias (con procedencia), avisa al recetar y ve la
 * equivalencia CIE de los Dx personales.
 */
class ResidenteDataQualityTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
    }

    public function test_perfil_trae_alergias_con_procedencia(): void
    {
        $this->storeConsultation(['allergy_status' => 'denied'])->assertRedirect();

        $out = json_decode((new PatientContextTool($this->patient->fresh(), $this->doctor))->handle(new Request(['section' => 'perfil'])), true);

        $this->assertSame('niega alergias', $out['alergias']['estado']);
        $this->assertSame('Dra. Prueba', $out['alergias']['procedencia']['registrado_por']);
        $this->assertSame(Consultation::latest('id')->value('id'), $out['alergias']['procedencia']['consulta_id']);
    }

    public function test_borrador_de_receta_avisa_alergia(): void
    {
        PatientAllergy::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'allergy_type' => 'MEDICAMENTO', 'allergen' => 'Penicilina', 'severity' => 'GRAVE', 'is_active' => true,
        ]);
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id]);

        $out = (new PrescriptionDraftTool($this->doctor, $this->patient))->handle(new Request([
            'consultation_id' => $c->id,
            'prescriptions' => [['medication' => 'Amoxicilina 500 mg']],
        ]));

        $this->assertStringContainsString('AVISO DE ALERGIA', $out);
        $this->assertStringContainsString('Penicilina', $out);
        $this->assertStringContainsString('```prescription-draft', $out);
    }

    public function test_consultas_muestran_equivalencia_de_dx_personal(): void
    {
        $cat = MedicalCatalog::create(['code' => 'PERS-X', 'description' => 'Endometriosis profunda', 'type' => 'PERSONAL', 'organization_id' => $this->org->id, 'mapped_cie10_code' => 'N80.0']);
        $c = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'created_by_user_id' => $this->doctor->id]);
        $c->diagnoses()->create(['code_system' => 'custom', 'code' => 'PERS-X', 'description' => 'Endometriosis profunda', 'is_primary' => true, 'medical_catalog_id' => $cat->id]);

        $out = json_decode((new PatientContextTool($this->patient, $this->doctor))->handle(new Request(['section' => 'consultas'])), true);

        $this->assertStringContainsString('equivale a CIE-10 N80.0', $out['consultas'][0]['diagnosticos'][0]);
    }

    public function test_instrucciones_conocen_las_funciones_nuevas(): void
    {
        $txt = (new ResidenteExpediente($this->doctor, $this->patient))->instructions();

        foreach (['ALERGIAS', 'Niega alergias', 'Codificar como', 'equivalencia CIE', 'exploración física'] as $needle) {
            $this->assertStringContainsString($needle, $txt);
        }
    }
}
