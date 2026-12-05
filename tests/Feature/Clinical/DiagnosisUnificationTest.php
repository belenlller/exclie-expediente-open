<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Models\Doctor;
use App\Models\MedicalCatalog;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiagnosisUnificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
    }

    public function test_diagnosis_saves_as_gen3(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($user, ['role' => 'doctor']);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        $catalog = MedicalCatalog::create([
            'code' => 'A09',
            'description' => 'Diarrea y gastroenteritis de presunto origen infeccioso',
            'type' => 'CIE10',
        ]);

        $dto = new ConsultationDTO(
            organizationId: $org->id,
            patientId: $patient->id,
            createdByUserId: $user->id,
            doctorId: $doctor->id,
            serviceId: null,
            consultedAt: now()->toDateTimeString(),
            visitKind: null,
            clinicOrHospital: null,
            consultCharge: null,
            pulse: null,
            bpSystolic: null,
            bpDiastolic: null,
            respiratoryRate: null,
            temperatureC: null,
            oxygenSaturation: null,
            glucoseMgDl: null,
            weightKg: null,
            heightM: null,
            bmi: null,
            reason: 'Diarrea aguda',
            subjective: null,
            objective: null,
            assessment: null,
            plan: null,
            extraNotes: null,
            reviewOfSystems: null,
            physicalExam: null,
            specialtyCode: null,
            specialtyData: null,
            specialtyVisualData: null,
            medicalNotes: null,
            diagnoses: [
                ['id' => $catalog->id, 'type' => 'PRIMARY', 'notes' => null],
            ],
        );

        $consultation = app(CreateConsultationAction::class)->execute($dto);

        // Diagnoses must be saved in the unified Gen 3 table
        $this->assertDatabaseHas('consultation_diagnoses', [
            'consultation_id' => $consultation->id,
            'code' => 'A09',
            'description' => 'Diarrea y gastroenteritis de presunto origen infeccioso',
            'medical_catalog_id' => $catalog->id,
            'is_primary' => true,
        ]);

        // Must NOT be saved in legacy Gen 2 tables
        $this->assertDatabaseMissing('consultation_diagnoses_cie11', [
            'consultation_id' => $consultation->id,
        ]);
        $this->assertDatabaseMissing('consultation_diagnoses_custom', [
            'consultation_id' => $consultation->id,
        ]);
    }

    public function test_diagnosis_supports_icd10_icd11_custom(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($user, ['role' => 'doctor']);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        // Create catalogs with 3 different code systems
        $catalogIcd10 = MedicalCatalog::create([
            'code' => 'E11.9',
            'description' => 'Diabetes mellitus tipo 2 sin complicaciones',
            'type' => 'CIE10',
        ]);

        $catalogIcd11 = MedicalCatalog::create([
            'code' => '5A11',
            'description' => 'Diabetes mellitus tipo 2',
            'type' => 'CIE11',
        ]);

        $catalogCustom = MedicalCatalog::create([
            'code' => 'CUSTOM-001',
            'description' => 'Síndrome metabólico del consultorio',
            'type' => 'PERSONAL',
            'organization_id' => $org->id,
        ]);

        $dto = new ConsultationDTO(
            organizationId: $org->id,
            patientId: $patient->id,
            createdByUserId: $user->id,
            doctorId: $doctor->id,
            serviceId: null,
            consultedAt: now()->toDateTimeString(),
            visitKind: null,
            clinicOrHospital: null,
            consultCharge: null,
            pulse: null,
            bpSystolic: null,
            bpDiastolic: null,
            respiratoryRate: null,
            temperatureC: null,
            oxygenSaturation: null,
            glucoseMgDl: null,
            weightKg: null,
            heightM: null,
            bmi: null,
            reason: 'Control metabólico',
            subjective: null,
            objective: null,
            assessment: null,
            plan: null,
            extraNotes: null,
            reviewOfSystems: null,
            physicalExam: null,
            specialtyCode: null,
            specialtyData: null,
            specialtyVisualData: null,
            medicalNotes: null,
            diagnoses: [
                ['id' => $catalogIcd10->id, 'type' => 'PRIMARY', 'notes' => null],
                ['id' => $catalogIcd11->id, 'type' => 'SECONDARY', 'notes' => null],
                ['id' => $catalogCustom->id, 'type' => 'SECONDARY', 'notes' => 'Diagnóstico personal'],
            ],
        );

        $consultation = app(CreateConsultationAction::class)->execute($dto);

        // CIE10 → code_system = 'icd10'
        $this->assertDatabaseHas('consultation_diagnoses', [
            'consultation_id' => $consultation->id,
            'code_system' => 'icd10',
            'code' => 'E11.9',
            'is_primary' => true,
        ]);

        // CIE11 → code_system = 'icd11'
        $this->assertDatabaseHas('consultation_diagnoses', [
            'consultation_id' => $consultation->id,
            'code_system' => 'icd11',
            'code' => '5A11',
            'is_primary' => false,
        ]);

        // PERSONAL → code_system = 'custom'
        $this->assertDatabaseHas('consultation_diagnoses', [
            'consultation_id' => $consultation->id,
            'code_system' => 'custom',
            'code' => 'CUSTOM-001',
            'is_primary' => false,
            'notes' => 'Diagnóstico personal',
        ]);
    }
}
