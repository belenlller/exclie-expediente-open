<?php

namespace Tests\Feature\PatientPortal;

use App\Http\Resources\ConsultationResource;
use App\Models\Consultation;
use App\Models\ConsultationPrescription;
use App\Models\ConsultationStudyOrder;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientInsurance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Portal fase 1 (2026-11-09): el portal leía columnas que no existen en aseguradoras, indicaciones de receta y
 * estudios solicitados, y el paciente veía renglones vacíos o «—». (Estudios de imagen, informes de radiología y
 * bioseñales se corrigieron en fix/portal-seguridad-2026-11-09: PatientPortalRadiologyReportsTest.)
 */
class PatientPortalExpedienteColumnsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctorUser;

    private User $patientUser;

    private Patient $patient;

    private Consultation $consultation;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Super Admin', 'Administrador'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->withoutMiddleware(\App\Http\Middleware\EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org Columnas', 'slug' => 'org-columnas-'.uniqid(), 'status' => 'active']);
        $this->doctorUser = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true, 'password_changed_at' => now()]);
        $this->doctorUser->assignRole('Médico');
        $this->patientUser = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true, 'password_changed_at' => now()]);
        $this->patientUser->assignRole('Paciente');
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->patientUser->id,
            'created_by_user_id' => $this->doctorUser->id]);
        $doctor = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctorUser->id]);
        $this->consultation = Consultation::create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'doctor_id' => $doctor->id,
            'consulted_at' => now(), 'visit_kind' => 'PRIMERA_VEZ', 'created_by_user_id' => $this->doctorUser->id,
        ]);
    }

    public function test_aseguradoras_con_plan_y_vigencia(): void
    {
        PatientInsurance::create(['patient_id' => $this->patient->id, 'insurance_company' => 'Seguros de Prueba', 'policy_number' => 'POL-001',
            'plan_type' => 'Plan Integral', 'effective_date' => '2026-01-01', 'expiration_date' => '2026-12-31', 'is_active' => true]);

        $this->actingAs($this->patientUser)->get(route('portal.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('expediente.insurances.0.insurance_company', 'Seguros de Prueba')
                ->where('expediente.insurances.0.plan_name', 'Plan Integral')
                ->where('expediente.insurances.0.valid_from', '2026-01-01')
                ->where('expediente.insurances.0.valid_until', '2026-12-31'));
    }

    public function test_indicaciones_de_la_receta_y_estudios_solicitados(): void
    {
        ConsultationPrescription::create(['consultation_id' => $this->consultation->id, 'medication' => 'Paracetamol 500 mg',
            'dosage' => '1 tableta', 'frequency' => 'Cada 8 h', 'duration' => '3 días', 'notes' => 'Tomar con alimentos']);
        ConsultationStudyOrder::create(['consultation_id' => $this->consultation->id, 'study_name' => 'Biometría hemática',
            'instructions' => 'Ayuno de 8 horas', 'type' => 'Laboratorio']);

        // Inicio del portal: lista de recetas.
        $this->actingAs($this->patientUser)->get(route('portal.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('expediente.prescriptions.0.medication_name', 'Paracetamol 500 mg')
                ->where('expediente.prescriptions.0.instructions', 'Tomar con alimentos'));

        // Detalle de consulta (ConsultationResource, vista de paciente).
        $request = request();
        $request->setUserResolver(fn () => $this->patientUser);
        $payload = (new ConsultationResource($this->consultation->fresh()->load(['patient', 'doctor', 'prescriptions', 'studyOrders'])))
            ->toArray($request);

        $this->assertSame('Tomar con alimentos', $payload['prescriptions'][0]['instructions']);
        $this->assertSame('Biometría hemática', $payload['lab_requests'][0]['study_type']);
        $this->assertSame('Ayuno de 8 horas', $payload['lab_requests'][0]['description']);
        $this->assertSame('Laboratorio', $payload['lab_requests'][0]['type']);
    }
}
