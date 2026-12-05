<?php

namespace Tests\Feature\Clinical;

use App\Models\Consultation;
use App\Models\Dermatome;
use App\Models\DermatomeAssessment;
use App\Models\DermatomeAssessmentMark;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DermatomePatientScopedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
    }

    private function medico(Organization $org): User
    {
        $user = User::factory()->create([
            'current_organization_id' => $org->id,
            'password_changed_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
            // Crear evaluaciones exige la especialidad activa (DermatomeAssessmentPolicy).
            'active_specialties' => ['dermatomes'],
        ]);
        $org->users()->attach($user->id, ['role' => 'doctor']);

        return $user;
    }

    /**
     * Liga al médico con el paciente en `doctor_patient`: sin esto el
     * DoctorPatientScope oculta al paciente y el route-binding devuelve 404.
     */
    private function ligar(Patient $patient, User $user): void
    {
        $patient->doctors()->syncWithoutDetaching([$user->id => [
            'role' => 'owner',
            'permissions' => json_encode(['view_all_consultations' => true]),
            'granted_by_user_id' => $user->id,
            'access_granted_at' => now(),
        ]]);
    }

    private function dermatoma(): Dermatome
    {
        return Dermatome::firstOrCreate(
            ['code' => 'C5'],
            ['region' => 'cervical', 'spinal' => true, 'description' => 'Hombro y cara lateral del brazo', 'sort_order' => 1]
        );
    }

    public function test_assessment_belongs_to_patient_and_consultation_is_optional(): void
    {
        $org = Organization::factory()->create();
        $user = $this->medico($org);
        $patient = Patient::factory()->create(['organization_id' => $org->id]);

        $a = DermatomeAssessment::create([
            'patient_id' => $patient->id,
            'consultation_id' => null,
            'doctor_id' => $user->id,
            'organization_id' => $org->id,
            'figure' => 'male',
            'event_label' => 'Exploración inicial',
            'source_type' => 'native',
            'immutable' => false,
        ]);

        $this->assertSame($patient->id, $a->patient_id);
        $this->assertNull($a->consultation_id, 'La consulta debe poder quedar vacía.');
    }

    public function test_patient_accumulates_multiple_assessments_for_evolutions(): void
    {
        $org = Organization::factory()->create();
        $user = $this->medico($org);
        $patient = Patient::factory()->create(['organization_id' => $org->id]);

        foreach (['Exploración inicial', 'Control 2 semanas', 'Nuevo hallazgo L5'] as $label) {
            DermatomeAssessment::create([
                'patient_id' => $patient->id,
                'doctor_id' => $user->id,
                'organization_id' => $org->id,
                'figure' => 'female',
                'event_label' => $label,
                'source_type' => 'native',
                'immutable' => false,
            ]);
        }

        $this->assertCount(3, DermatomeAssessment::where('patient_id', $patient->id)->get());
    }

    public function test_index_by_patient_endpoint_returns_only_that_patients_assessments(): void
    {
        $org = Organization::factory()->create();
        $user = $this->medico($org);
        $a = Patient::factory()->create(['organization_id' => $org->id]);
        $b = Patient::factory()->create(['organization_id' => $org->id]);
        $this->ligar($a, $user);
        $this->ligar($b, $user);

        DermatomeAssessment::create([
            'patient_id' => $a->id, 'doctor_id' => $user->id, 'organization_id' => $org->id,
            'figure' => 'male', 'event_label' => 'De A', 'source_type' => 'native', 'immutable' => false,
        ]);
        DermatomeAssessment::create([
            'patient_id' => $b->id, 'doctor_id' => $user->id, 'organization_id' => $org->id,
            'figure' => 'male', 'event_label' => 'De B', 'source_type' => 'native', 'immutable' => false,
        ]);

        $this->actingAs($user)
            ->getJson(route('v2.patients.dermatome-assessments.index', ['patient' => $a->id]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonFragment(['event_label' => 'De A'])
            ->assertJsonMissing(['event_label' => 'De B']);
    }

    public function test_cannot_attach_assessment_to_a_consultation_of_another_patient(): void
    {
        $org = Organization::factory()->create();
        $user = $this->medico($org);
        $doctor = Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $user->id]);

        $a = Patient::factory()->create(['organization_id' => $org->id]);
        $b = Patient::factory()->create(['organization_id' => $org->id]);
        $this->ligar($a, $user);
        $this->ligar($b, $user);

        $consultaDeB = Consultation::create([
            'organization_id' => $org->id,
            'patient_id' => $b->id,
            'doctor_id' => $doctor->id,
            'consulted_at' => now(),
            'reason' => 'Consulta de B',
            'created_by_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson(route('v2.patients.dermatome-assessments.store', ['patient' => $a->id]), [
                'event_label' => 'Intento cruzado',
                'consultation_id' => $consultaDeB->id,
            ])
            ->assertStatus(422);
    }

    public function test_signing_without_consultation_stores_snapshot_under_patient_and_skips_consultation_image(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        // Con GOOGLE_CLOUD_STORAGE_BUCKET en .env la acción elige `gcs` y el
        // cliente real exige storage/app/google-credentials.json: falsearlo.
        \Illuminate\Support\Facades\Storage::fake('gcs');

        $org = Organization::factory()->create();
        $user = $this->medico($org);
        $patient = Patient::factory()->create(['organization_id' => $org->id]);

        $a = DermatomeAssessment::create([
            'patient_id' => $patient->id,
            'consultation_id' => null, // sin consulta anclada
            'doctor_id' => $user->id, 'organization_id' => $org->id,
            'figure' => 'male', 'event_label' => 'Sin consulta',
            'source_type' => 'native', 'immutable' => false,
        ]);

        // PNG 1x1 válido
        $png = 'data:image/png;base64,'.base64_encode(
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')
            .str_repeat("\0", 120) // superar el mínimo de 100 bytes
        );

        app(\App\Domain\Clinical\Actions\Dermatomes\SignDermatomeAssessmentAction::class)
            ->execute($a, $user, $png, ['width' => 100, 'height' => 200]);

        $a->refresh();

        // La ruta se agrupa por PACIENTE (antes quedaba "dermatomes//…").
        $this->assertStringContainsString("dermatomes/patients/{$patient->id}/", $a->snapshot_url);
        $this->assertStringNotContainsString('//', str_replace('dermatomes/', '', $a->snapshot_url));

        // Sin consulta no se crea entrada en la multimedia de ninguna consulta.
        $this->assertNull($a->consultation_image_id);
        $this->assertSame(0, \App\Models\ConsultationImage::count());
        $this->assertTrue($a->immutable);
    }

    public function test_signed_assessment_blocks_clinical_edits_but_allows_ai_summary(): void
    {
        $org = Organization::factory()->create();
        $user = $this->medico($org);
        $patient = Patient::factory()->create(['organization_id' => $org->id]);

        $a = DermatomeAssessment::create([
            'patient_id' => $patient->id, 'doctor_id' => $user->id, 'organization_id' => $org->id,
            'figure' => 'male', 'event_label' => 'Firmada', 'source_type' => 'native', 'immutable' => false,
        ]);
        DermatomeAssessmentMark::create([
            'dermatome_assessment_id' => $a->id,
            'dermatome_id' => $this->dermatoma()->id,
            'side' => 'left_anterior', 'color' => '#f44336',
            'pain_level' => 7, 'pain_type' => 'urente',
        ]);
        $a->update(['immutable' => true, 'signed_at' => now(), 'signed_by' => $user->id]);

        // El resumen IA es contenido derivado: sí se puede cachear.
        DermatomeAssessment::find($a->id)->update([
            'ai_summary' => ['summary' => 'Patrón radicular C5 izquierdo.', 'model' => 'gemini'],
        ]);
        $this->assertNotNull(DermatomeAssessment::find($a->id)->ai_summary);

        // El contenido clínico sigue blindado por NOM-004.
        $this->expectException(DomainException::class);
        DermatomeAssessment::find($a->id)->update(['event_label' => 'Alterada']);
    }
}
