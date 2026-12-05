<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Medication;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrescriptionNom004Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
    }

    public function test_prescription_links_to_medication_catalog(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($user, ['role' => 'doctor']);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        // Pre-create a medication in the catalog
        $medication = Medication::create([
            'organization_id' => $org->id,
            'name' => 'Metformina 850mg',
            'generic_name' => 'Metformina',
            'presentation' => 'Tableta',
            'concentration' => '850mg',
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
            reason: 'Control diabetes',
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
            prescriptions: [
                [
                    'medication' => 'Metformina 850mg',
                    'medication_id' => $medication->id,
                    'dosage' => '850mg',
                    'frequency' => 'Cada 12 horas',
                    'duration' => '30 días',
                    'notes' => 'Tomar con alimentos',
                    'route' => 'Oral',
                    'presentation' => 'Tableta',
                ],
            ],
        );

        $consultation = app(CreateConsultationAction::class)->execute($dto);

        // Verify prescription saved with medication catalog link
        $this->assertDatabaseHas('consultation_prescriptions', [
            'consultation_id' => $consultation->id,
            'medication' => 'Metformina 850mg',
            'medication_id' => $medication->id,
            'dosage' => '850mg',
            'frequency' => 'Cada 12 horas',
            'duration' => '30 días',
        ]);

        // Verify the relationship navigates correctly
        $prescription = ConsultationPrescription::where('consultation_id', $consultation->id)->first();
        $this->assertNotNull($prescription->medicationCatalog);
        $this->assertEquals($medication->id, $prescription->medicationCatalog->id);
        $this->assertEquals('Metformina 850mg', $prescription->medicationCatalog->name);
    }

    public function test_prescription_allows_free_text(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($user, ['role' => 'doctor']);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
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
            reason: 'Dolor articular',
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
            prescriptions: [
                [
                    'medication' => 'Remedio casero de hierbas',
                    'medication_id' => null,
                    'dosage' => '1 taza',
                    'frequency' => 'Cada 8 horas',
                    'duration' => '5 días',
                    'notes' => 'Preparar como infusión',
                    'route' => 'Oral',
                    'presentation' => null,
                ],
            ],
        );

        $consultation = app(CreateConsultationAction::class)->execute($dto);

        // Verify prescription saved without medication catalog link (free text)
        $this->assertDatabaseHas('consultation_prescriptions', [
            'consultation_id' => $consultation->id,
            'medication' => 'Remedio casero de hierbas',
            'medication_id' => null,
            'dosage' => '1 taza',
            'frequency' => 'Cada 8 horas',
        ]);

        // Verify the relationship returns null for catalog
        $prescription = ConsultationPrescription::where('consultation_id', $consultation->id)->first();
        $this->assertNull($prescription->medication_id);
        $this->assertNull($prescription->medicationCatalog);
        $this->assertEquals('Remedio casero de hierbas', $prescription->medication);
    }
}
