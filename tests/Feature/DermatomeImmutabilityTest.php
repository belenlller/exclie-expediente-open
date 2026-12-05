<?php

namespace Tests\Feature;

use App\Domain\Clinical\Actions\Dermatomes\DeleteMarkAction;
use App\Domain\Clinical\Actions\Dermatomes\UpdateMarkAction;
use App\Models\Consultation;
use App\Models\Dermatome;
use App\Models\DermatomeAssessment;
use App\Models\DermatomeAssessmentMark;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * NOM-004: un assessment de dermatomas firmado es inmutable — sus marks no se
 * editan ni se borran, y el assessment mismo no se actualiza ni se elimina.
 */
class DermatomeImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    private function makeSignedAssessmentWithMark(): array
    {
        $organization = Organization::create([
            'name' => 'Org Dermatomas',
            'slug' => 'org-dermatomas',
            'status' => 'active',
        ]);

        $doctor = User::factory()->create(['current_organization_id' => $organization->id]);

        $patient = Patient::factory()->create([
            'organization_id' => $organization->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $consultation = Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patient->id,
            'created_by_user_id' => $doctor->id,
        ]);

        $dermatome = Dermatome::create([
            'code' => 'C5',
            'region' => 'cervical',
            'spinal' => true,
            'description' => 'Cara lateral del brazo',
            'sort_order' => 1,
        ]);

        $assessment = DermatomeAssessment::create([
            // La evaluación pertenece al paciente; la consulta es el ancla opcional.
            'patient_id' => $patient->id,
            'consultation_id' => $consultation->id,
            'doctor_id' => $doctor->id,
            'organization_id' => $organization->id,
            'figure' => 'male',
            'event_label' => 'Valoración inicial',
            'immutable' => false,
        ]);

        $mark = DermatomeAssessmentMark::create([
            'dermatome_assessment_id' => $assessment->id,
            'dermatome_id' => $dermatome->id,
            'side' => 'left',
            'color' => '#FF0000',
            'pain_level' => 5,
        ]);

        // Firmar (estado inmutable)
        $assessment->forceFill([
            'immutable' => true,
            'signed_at' => now(),
            'signed_by' => $doctor->id,
        ])->save();

        return [$assessment->refresh(), $mark->refresh()];
    }

    public function test_signed_assessment_marks_cannot_be_updated(): void
    {
        [, $mark] = $this->makeSignedAssessmentWithMark();

        $this->expectException(DomainException::class);

        app(UpdateMarkAction::class)->execute($mark, ['pain_level' => 9]);
    }

    public function test_signed_assessment_marks_cannot_be_deleted(): void
    {
        [, $mark] = $this->makeSignedAssessmentWithMark();

        $this->expectException(DomainException::class);

        app(DeleteMarkAction::class)->execute($mark);
    }

    public function test_signed_assessment_cannot_be_updated(): void
    {
        [$assessment] = $this->makeSignedAssessmentWithMark();

        $this->expectException(DomainException::class);

        $assessment->update(['notes' => 'intento de edición post-firma']);
    }
}
