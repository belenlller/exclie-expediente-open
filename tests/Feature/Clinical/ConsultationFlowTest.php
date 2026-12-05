<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\CreateConsultationAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\MedicalCatalog;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConsultationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
    }

    public function test_create_consultation_with_all_relationships(): void
    {
        // ── Setup ────────────────────────────────────────────
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($user, ['role' => 'doctor']);

        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        $catalog = MedicalCatalog::create([
            'code' => 'J06.9',
            'description' => 'Infección aguda de vías respiratorias superiores',
            'type' => 'CIE10',
        ]);

        // ── Build DTO with all relationship data ─────────────
        $dto = new ConsultationDTO(
            organizationId: $org->id,
            patientId: $patient->id,
            createdByUserId: $user->id,
            doctorId: $doctor->id,
            serviceId: null,
            consultedAt: now()->toDateTimeString(),
            visitKind: 'PRIMERA_VEZ',
            clinicOrHospital: null,
            consultCharge: 500.00,
            pulse: 72,
            bpSystolic: 120,
            bpDiastolic: 80,
            respiratoryRate: 16,
            temperatureC: 36.5,
            oxygenSaturation: 98,
            glucoseMgDl: 90,
            weightKg: 70.5,
            heightM: 1.70,
            bmi: 24.4,
            reason: 'Dolor de garganta',
            subjective: 'Paciente refiere dolor de garganta desde hace 2 días.',
            objective: 'Faringe hiperémica, amígdalas aumentadas.',
            assessment: 'Faringitis aguda de probable origen viral.',
            plan: 'Tratamiento sintomático. Revalorar en 48h.',
            extraNotes: null,
            reviewOfSystems: null,
            physicalExam: null,
            specialtyCode: null,
            specialtyData: null,
            specialtyVisualData: null,
            medicalNotes: null,
            diagnoses: [
                ['id' => $catalog->id, 'type' => 'PRIMARY', 'notes' => 'Diagnóstico principal'],
            ],
            prescriptions: [
                [
                    'medication' => 'Amoxicilina 500mg',
                    'medication_id' => null,
                    'dosage' => '500mg',
                    'frequency' => 'Cada 8 horas',
                    'duration' => '7 días',
                    'notes' => null,
                    'route' => 'Oral',
                    'presentation' => 'Cápsula',
                ],
            ],
            vaccines: [
                [
                    'vaccine_name' => 'Influenza 2025-2026',
                    'dose_type' => 'Única',
                    'application_date' => now()->toDateString(),
                    'notes' => null,
                    'lot_number' => 'LOT-2025-001',
                    'expiry_date' => now()->addYear()->toDateString(),
                    'manufacturer' => 'Sanofi Pasteur',
                    'vaccine_code' => 'INF-2025',
                ],
            ],
            medicalOrders: [
                [
                    'type' => 'Laboratorio',
                    'content' => '<p>Biometría hemática completa</p>',
                    'notes' => 'Urgente',
                ],
            ],
            surgicalNote: [
                'surgeon' => 'Dr. García López',
                'procedure_name' => 'Apendicectomía',
                'description' => 'Procedimiento sin complicaciones',
            ],
        );

        // ── Execute ──────────────────────────────────────────
        $consultation = app(CreateConsultationAction::class)->execute($dto);

        // ── Assert consultation ──────────────────────────────
        $this->assertInstanceOf(Consultation::class, $consultation);

        $this->assertDatabaseHas('consultations', [
            'id' => $consultation->id,
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'reason' => 'Dolor de garganta',
            'visit_kind' => 'PRIMERA_VEZ',
        ]);

        // ── Assert diagnoses (Gen 3) ─────────────────────────
        $this->assertDatabaseHas('consultation_diagnoses', [
            'consultation_id' => $consultation->id,
            'code_system' => 'icd10',
            'code' => 'J06.9',
            'is_primary' => true,
            'notes' => 'Diagnóstico principal',
        ]);

        // ── Assert prescriptions ─────────────────────────────
        $this->assertDatabaseHas('consultation_prescriptions', [
            'consultation_id' => $consultation->id,
            'medication' => 'Amoxicilina 500mg',
            'dosage' => '500mg',
            'frequency' => 'Cada 8 horas',
            'duration' => '7 días',
        ]);

        // ── Assert vaccines ──────────────────────────────────
        $this->assertDatabaseHas('consultation_vaccines', [
            'consultation_id' => $consultation->id,
            'vaccine_name' => 'Influenza 2025-2026',
            'lot_number' => 'LOT-2025-001',
            'manufacturer' => 'Sanofi Pasteur',
        ]);

        // ── Assert medical orders ────────────────────────────
        $this->assertDatabaseHas('consultation_orders', [
            'consultation_id' => $consultation->id,
            'type' => 'Laboratorio',
        ]);

        // ── Assert surgical note ─────────────────────────────
        $this->assertDatabaseHas('consultation_surgical_notes', [
            'consultation_id' => $consultation->id,
            'surgeon' => 'Dr. García López',
        ]);
    }

    public function test_consultation_uses_transaction(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $org->users()->attach($user, ['role' => 'doctor']);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);
        $doctor = Doctor::factory()->create([
            'organization_id' => $org->id,
            'user_id' => $user->id,
        ]);

        // Provide a prescription with a non-existent medication_id (FK violation).
        // This will cause a real DB error during relationship saving,
        // which should trigger a full transaction rollback.
        $dto = new ConsultationDTO(
            organizationId: $org->id,
            patientId: $patient->id,
            createdByUserId: $user->id,
            doctorId: $doctor->id,
            serviceId: null,
            consultedAt: now()->toDateTimeString(),
            visitKind: 'PRIMERA_VEZ',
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
            reason: 'Revisión general',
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
                    'medication' => 'Medicamento Test',
                    'medication_id' => 99999, // Non-existent FK → constraint violation
                    'dosage' => '100mg',
                    'frequency' => 'Cada 8 horas',
                    'duration' => '5 días',
                    'notes' => null,
                    'route' => 'Oral',
                    'presentation' => null,
                ],
            ],
        );

        // Action should throw QueryException (FK violation), triggering rollback
        $thrown = false;
        try {
            app(CreateConsultationAction::class)->execute($dto);
        } catch (QueryException $e) {
            $thrown = true;
        }

        $this->assertTrue($thrown, 'Se esperaba una QueryException por FK violation');

        // Verify rollback: no consultation should have been persisted
        $this->assertDatabaseCount('consultations', 0);
    }

    public function test_consultation_soft_deletes(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create(['current_organization_id' => $org->id]);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $user->id]);

        $consultation = Consultation::factory()->create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $user->id,
        ]);

        $consultationId = $consultation->id;

        // Soft delete
        $consultation->delete();

        // Not visible in normal queries
        $this->assertNull(Consultation::find($consultationId));

        // Still exists in DB (soft deleted)
        $trashed = Consultation::withTrashed()->find($consultationId);
        $this->assertNotNull($trashed);
        $this->assertTrue($trashed->trashed());

        // Record remains in the database table
        $this->assertDatabaseHas('consultations', ['id' => $consultationId]);
    }

    public function test_consultation_requires_validation(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create([
            'current_organization_id' => $org->id,
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $org->users()->attach($user, ['role' => 'doctor']);

        $this->actingAs($user);

        // POST with a non-existent patient_id to trigger exists validation.
        // Web routes return 302 redirect with errors in session (not 422 JSON).
        $response = $this->from(route('clinical.consultations.create'))
            ->post(route('clinical.consultations.store'), [
                'patient_id' => 99999,
            ]);

        $response->assertRedirect();
        $response->assertSessionHasErrors(['patient_id']);
    }
}
