<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\SaveConsultationRelationshipsAction;
use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Models\Consultation;
use App\Models\ConsultationSurgicalNote;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Caso de un médico usuario (2026-06-10 00:29): nota quirúrgica con solo
 * diagnosis_pre_op (autollenado del frontend) tronaba con
 * "surgeon cannot be null". El fallback usa al médico tratante.
 */
class SurgicalNoteFallbackTest extends TestCase
{
    use RefreshDatabase;

    private function makeConsultation(): Consultation
    {
        $org = Organization::create(['name' => 'Org SN', 'slug' => 'org-sn', 'status' => 'active']);
        $doctor = User::factory()->create(['current_organization_id' => $org->id]);
        $patient = Patient::factory()->create([
            'organization_id' => $org->id,
            'created_by_user_id' => $doctor->id,
        ]);

        return Consultation::factory()->create([
            'organization_id' => $org->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $doctor->id,
        ]);
    }

    private function dtoWithSurgicalNote(Consultation $c, array $note): ConsultationDTO
    {
        return new ConsultationDTO(
            organizationId: (int) $c->organization_id,
            patientId: (int) $c->patient_id,
            createdByUserId: (int) $c->created_by_user_id,
            doctorId: null, serviceId: null, consultedAt: null, visitKind: null,
            clinicOrHospital: null, consultCharge: null, pulse: null,
            bpSystolic: null, bpDiastolic: null, respiratoryRate: null,
            temperatureC: null, oxygenSaturation: null, glucoseMgDl: null,
            weightKg: null, heightM: null, bmi: null, reason: null,
            subjective: null, objective: null, assessment: null, plan: null,
            extraNotes: null, reviewOfSystems: null, physicalExam: null,
            specialtyCode: null, specialtyData: null, specialtyVisualData: null,
            medicalNotes: null,
            surgicalNote: $note,
        );
    }

    public function test_nota_con_solo_diagnostico_preop_no_truena_y_usa_fallback_de_cirujano(): void
    {
        $consultation = $this->makeConsultation();
        $this->actingAs($consultation->createdByUser ?? User::find($consultation->created_by_user_id));

        $dto = $this->dtoWithSurgicalNote($consultation, [
            'diagnosis_pre_op' => 'I10X - HIPERTENSIÓN ESENCIAL (PRIMARIA)',
        ]);

        app(SaveConsultationRelationshipsAction::class)->execute($consultation, $dto);

        $note = ConsultationSurgicalNote::withoutGlobalScopes()
            ->where('consultation_id', $consultation->id)->first();

        $this->assertNotNull($note);
        $this->assertNotNull($note->surgeon, 'surgeon NOT NULL: el fallback debe llenarlo');
        $this->assertSame('I10X - HIPERTENSIÓN ESENCIAL (PRIMARIA)', $note->diagnosis_pre_op);
    }

    public function test_nota_completamente_vacia_no_se_guarda(): void
    {
        $consultation = $this->makeConsultation();

        $dto = $this->dtoWithSurgicalNote($consultation, [
            'surgeon' => '', 'findings' => '   ',
        ]);

        app(SaveConsultationRelationshipsAction::class)->execute($consultation, $dto);

        $this->assertSame(0, ConsultationSurgicalNote::withoutGlobalScopes()
            ->where('consultation_id', $consultation->id)->count());
    }
}
