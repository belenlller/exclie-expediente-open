<?php

namespace Tests\Feature\Clinical\Quality;

use App\Domain\Clinical\Services\PatientAllergyStatusService;
use App\Models\Consultation;
use App\Models\PatientAllergy;
use App\Models\PatientAntecedent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Alergias en la consulta: "Niega alergias" por defecto con procedencia, sin sobrescribir las
 * existentes, y aviso al recetar (auditoría calidad 2026-10-02).
 */
class AllergyStatusTest extends TestCase
{
    use QualityTestContext;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpQualityContext();
    }

    private function service(): PatientAllergyStatusService
    {
        return app(PatientAllergyStatusService::class);
    }

    public function test_sin_alergias_el_estado_es_desconocido_y_el_formulario_lo_recibe(): void
    {
        $this->assertSame('unknown', $this->service()->resolve($this->patient)['status']);

        $this->actingAs($this->doctor)
            ->get(route('v2.consultations.create', ['patient_id' => $this->patient->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('allergyState.status', 'unknown')->has('allergyState.families'));
    }

    public function test_guardar_con_niega_alergias_queda_en_expediente_con_procedencia(): void
    {
        $this->storeConsultation(['allergy_status' => 'denied'])->assertRedirect();

        $c = Consultation::latest('id')->first();
        $this->assertSame('denied', $c->allergy_status);

        $p = $this->patient->fresh();
        $this->assertSame('denied', $p->allergy_status);
        $this->assertSame($this->doctor->id, (int) $p->allergy_status_recorded_by_user_id);
        $this->assertSame($c->id, (int) $p->allergy_status_consultation_id);
        $this->assertNotNull($p->allergy_status_recorded_at);

        $state = $this->service()->resolve($p);
        $this->assertSame('denied', $state['status']);
        $this->assertSame('Dra. Prueba', $state['provenance']['recorded_by']);
        $this->assertSame($c->id, $state['provenance']['consultation_id']);
    }

    public function test_tiene_alergias_crea_registros_con_consulta_y_medico(): void
    {
        $this->storeConsultation([
            'allergy_status' => 'present',
            'allergies' => [
                ['allergen' => 'Penicilina', 'allergy_type' => 'MEDICAMENTO', 'severity' => 'GRAVE'],
                ['allergen' => ''], // fila vacía: se ignora
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $c = Consultation::latest('id')->first();
        $rows = PatientAllergy::withoutGlobalScopes()->where('patient_id', $this->patient->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame('Penicilina', $rows[0]->allergen);
        $this->assertSame('GRAVE', $rows[0]->severity);
        $this->assertSame($c->id, (int) $rows[0]->consultation_id);
        $this->assertSame($this->doctor->id, (int) $rows[0]->created_by_user_id);
        $this->assertSame('present', $c->allergy_status);
        $this->assertSame('present', $this->patient->fresh()->allergy_status);
    }

    public function test_tiene_alergias_sin_escribir_cual_no_inventa_nada(): void
    {
        $this->storeConsultation(['allergy_status' => 'present', 'allergies' => [['allergen' => '']]])->assertRedirect();

        $this->assertNull($this->patient->fresh()->allergy_status);
        $this->assertNull(Consultation::latest('id')->first()->allergy_status);
    }

    public function test_niega_no_sobrescribe_alergias_existentes(): void
    {
        PatientAllergy::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'allergy_type' => 'MEDICAMENTO', 'allergen' => 'Sulfas', 'severity' => 'MODERADA', 'is_active' => true,
        ]);

        $this->storeConsultation(['allergy_status' => 'denied'])->assertRedirect();

        $this->assertNotSame('denied', $this->patient->fresh()->allergy_status);
        $state = $this->service()->resolve($this->patient->fresh());
        $this->assertSame('present', $state['status']);
        $this->assertSame('Sulfas', $state['allergies'][0]['allergen']);
    }

    public function test_sin_campo_allergy_status_no_toca_el_expediente(): void
    {
        $this->storeConsultation()->assertRedirect();

        $this->assertNull($this->patient->fresh()->allergy_status);
        $this->assertNull(Consultation::latest('id')->first()->allergy_status);
    }

    public function test_antecedentes_de_texto_v1_se_interpretan(): void
    {
        PatientAntecedent::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'antecedent_type' => 'NO_PATOLOGICO', 'description' => "Alergias: Penicilina, sulfas\nTabaquismo: negado",
        ]);

        $state = $this->service()->resolve($this->patient);
        $this->assertSame('present', $state['status']);
        $this->assertSame(['Penicilina', 'sulfas'], array_column($state['allergies'], 'allergen'));
        $this->assertSame('antecedente', $state['allergies'][0]['source']);
    }

    public function test_antecedente_negado_y_etiquetas_pegadas_de_v1_cuentan_como_niega(): void
    {
        PatientAntecedent::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'antecedent_type' => 'NO_PATOLOGICO', 'description' => 'Alergias: tabaquismo (+)',
        ]);
        // Campo vacío en v1 (solo la etiqueta del siguiente antecedente) = no interrogado
        $this->assertSame('unknown', $this->service()->resolve($this->patient)['status']);

        PatientAntecedent::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'antecedent_type' => 'PATOLOGICO', 'description' => 'Alergias: negadas',
        ]);

        $state = $this->service()->resolve($this->patient);
        $this->assertSame('denied', $state['status']);
        $this->assertSame([], $state['allergies']);
    }

    public function test_conflicto_medicamento_por_nombre_y_por_familia(): void
    {
        PatientAllergy::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'allergy_type' => 'MEDICAMENTO', 'allergen' => 'Penicilina', 'severity' => 'GRAVE', 'is_active' => true,
        ]);

        $svc = $this->service();
        $this->assertSame(['Penicilina'], $svc->medicationConflicts($this->patient, 'Amoxil', 'Amoxicilina'));
        $this->assertSame(['Penicilina'], $svc->medicationConflicts($this->patient, 'PENICILINA BENZATÍNICA'));
        $this->assertSame([], $svc->medicationConflicts($this->patient, 'Paracetamol'));
    }

    public function test_lo_declarado_por_el_paciente_en_su_cuestionario_cuenta_y_se_distingue(): void
    {
        $this->patient->forceFill(['no_known_allergies' => true, 'intake_updated_at' => now()])->save();
        $state = $this->service()->resolve($this->patient->fresh());
        $this->assertSame('denied', $state['status']);
        $this->assertSame('paciente', $state['provenance']['source']);

        // La negación que registra el médico en consulta tiene prioridad sobre la del paciente.
        $this->storeConsultation(['allergy_status' => 'denied'])->assertRedirect();
        $this->assertSame('consulta', $this->service()->resolve($this->patient->fresh())['provenance']['source']);

        // Una alergia capturada por el paciente cuenta (presente) con origen "paciente".
        PatientAllergy::create(['patient_id' => $this->patient->id, 'organization_id' => $this->patient->organization_id,
            'allergen' => 'Penicilina', 'is_active' => true, 'source' => 'patient_intake']);
        $state = $this->service()->resolve($this->patient->fresh());
        $this->assertSame('present', $state['status']);
        $this->assertSame('paciente', $state['allergies'][0]['source']);
    }
}
