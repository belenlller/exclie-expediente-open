<?php

namespace Tests\Feature\Security;

use App\Domain\Privacy\Services\PatientConsentGate;
use App\Domain\Scheduling\Actions\ScheduleTelemedicineAction;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientConsent;
use App\Models\PatientShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P1-3 (2026-11-02): «telemedicina» y «compartir con otros médicos» ya se aplican; sin decisión registrada se permite.
 */
class ConsentimientosAplicadosTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private User $patientUser;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Super Admin', 'Administrador', 'Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($this->org->id);
        $this->patientUser = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->patientUser->assignRole('Paciente');
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id, 'user_id' => $this->patientUser->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    private function decide(string $purpose, string $status): void
    {
        PatientConsent::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'purpose' => $purpose,
            'status' => $status, 'version' => 1, 'user_id' => $this->patientUser->id, 'decided_at' => now()]);
    }

    public function test_sin_decision_registrada_se_permite(): void
    {
        $this->assertTrue(PatientConsentGate::allows($this->patient, 'telemedicine'));
        $this->assertTrue(PatientConsentGate::allows($this->patient, 'share_doctors'));
    }

    public function test_telemedicina_revocada_bloquea_agendar_teleconsulta(): void
    {
        $this->decide('telemedicine', PatientConsent::REVOKED);

        $this->expectException(ValidationException::class);
        app(ScheduleTelemedicineAction::class)->execute($this->patient, $this->doctor, now()->addDay()->toDateString(), '10:00');
    }

    public function test_compartir_revocado_bloquea_al_medico_pero_no_al_paciente(): void
    {
        $this->decide('share_doctors', PatientConsent::REVOKED);
        $payload = ['doctor_email' => 'colega@example.test', 'shared_categories' => [PatientShare::CATEGORY_DIAGNOSES]];

        $this->actingAs($this->doctor)->post("/portal/patient/{$this->patient->id}/shares", $payload)->assertSessionHasErrors('doctor_email');
        $this->assertSame(0, PatientShare::count());

        $this->actingAs($this->patientUser)->post("/portal/patient/{$this->patient->id}/shares", $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, PatientShare::count());
    }
}
