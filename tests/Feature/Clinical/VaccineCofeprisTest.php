<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VaccineCofeprisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
    }

    public function test_vaccine_saves_cofepris_fields(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($user, ['role' => 'doctor']);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        $expiryDate = now()->addMonths(6)->toDateString();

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
            reason: 'Vacunación',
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
            vaccines: [
                [
                    'vaccine_name' => 'Vacuna contra COVID-19 Pfizer-BioNTech',
                    'dose_type' => 'Refuerzo',
                    'application_date' => now()->toDateString(),
                    'notes' => 'Aplicada en deltoides izquierdo',
                    'lot_number' => 'FN8401',
                    'expiry_date' => $expiryDate,
                    'manufacturer' => 'Pfizer-BioNTech',
                    'vaccine_code' => 'CVX-208',
                ],
            ],
        );

        $consultation = app(CreateConsultationAction::class)->execute($dto);

        // Verify all COFEPRIS traceability fields are persisted
        $this->assertDatabaseHas('consultation_vaccines', [
            'consultation_id' => $consultation->id,
            'vaccine_name' => 'Vacuna contra COVID-19 Pfizer-BioNTech',
            'dose_type' => 'Refuerzo',
            'lot_number' => 'FN8401',
            'manufacturer' => 'Pfizer-BioNTech',
            'vaccine_code' => 'CVX-208',
        ]);

        // Verify expiry_date and other fields via model
        $vaccine = $consultation->vaccines()->first();
        $this->assertNotNull($vaccine);
        $this->assertEquals('FN8401', $vaccine->lot_number);
        $this->assertEquals($expiryDate, $vaccine->expiry_date->toDateString());
        $this->assertEquals('Pfizer-BioNTech', $vaccine->manufacturer);
        $this->assertEquals('CVX-208', $vaccine->vaccine_code);
    }
}
