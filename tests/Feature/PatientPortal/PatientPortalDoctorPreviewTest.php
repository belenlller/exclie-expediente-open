<?php

namespace Tests\Feature\PatientPortal;

use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\ConsultationPrescription;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Portal fase 1 (2026-11-09): el médico que abre /portal/patient/{id} ve una vista previa de lo que ve su paciente.
 * El servidor le entrega el mismo contenido filtrado que al paciente (sin SOAP), no el registro clínico completo.
 */
class PatientPortalDoctorPreviewTest extends TestCase
{
    use RefreshDatabase;

    private const PRIVADO = ['SUBJETIVO-PRIVADO-551', 'OBJETIVO-PRIVADO-551', 'ANALISIS-PRIVADO-551', 'PLAN-PRIVADO-551', 'NOTA-PRIVADA-551'];

    private Organization $org;

    private User $doctorUser;

    private User $patientUser;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Medico', 'Paciente', 'Super Admin', 'Administrador'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->withoutMiddleware(\App\Http\Middleware\EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org Vista', 'slug' => 'org-vista-'.uniqid(), 'status' => 'active']);
        $this->doctorUser = $this->doctorIn($this->org, 'Médico');
        $this->patientUser = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $this->patientUser->assignRole('Paciente');
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->patientUser->id,
            'created_by_user_id' => $this->doctorUser->id, 'medical_notes' => 'NOTA-PRIVADA-551']);
        $this->patient->doctors()->attach($this->doctorUser->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $doctor = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctorUser->id]);
        $consultation = Consultation::create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'doctor_id' => $doctor->id,
            'consulted_at' => now()->subDay(), 'visit_kind' => 'PRIMERA_VEZ', 'created_by_user_id' => $this->doctorUser->id,
            'subjective' => self::PRIVADO[0], 'objective' => self::PRIVADO[1], 'assessment' => self::PRIVADO[2], 'plan' => self::PRIVADO[3],
            'extra_notes' => self::PRIVADO[4], 'pulse' => 72,
        ]);
        ConsultationPrescription::create(['consultation_id' => $consultation->id, 'medication' => 'Paracetamol de prueba',
            'dosage' => '500 mg', 'frequency' => 'Cada 8 h', 'duration' => '3 días', 'notes' => 'Tomar con alimentos']);
    }

    private function doctorIn(Organization $org, string $role): User
    {
        $u = User::factory()->create(['current_organization_id' => $org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $u->assignRole($role);
        $u->organizations()->attach($org->id);

        return $u;
    }

    /** Lo que recibe el navegador en la página del portal, sin los datos de sesión compartidos. */
    private function portalProps(\Illuminate\Testing\TestResponse $res): array
    {
        return collect($res->viewData('page')['props'])
            ->only(['expediente', 'recent_consultations', 'selectedPatient', 'kpis', 'stats', 'shared_resources', 'patient_vaccines'])
            ->all();
    }

    public function test_el_medico_recibe_lo_mismo_que_el_paciente_y_sin_soap(): void
    {
        $comoPaciente = $this->actingAs($this->patientUser)->get(route('v2.portal.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('V2/PatientPortal/Index')->where('isDoctor', false));

        $comoMedico = $this->actingAs($this->doctorUser)->get(route('v2.portal.patient.summary', $this->patient->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/Index')
                ->where('isDoctor', true)
                ->has('expediente.consultations', 1)
                ->where('expediente.consultations.0.vital_signs.pulse', 72)
                ->where('expediente.consultations.0.prescriptions.0.instructions', 'Tomar con alimentos')
                ->missing('expediente.consultations.0.subjective')
                ->missing('expediente.consultations.0.plan')
                ->has('recent_consultations', 1)
                ->missing('recent_consultations.0.assessment')
                ->where('expediente.active_prescriptions.0.medication_name', 'Paracetamol de prueba'));

        $json = json_encode($this->portalProps($comoMedico), JSON_UNESCAPED_UNICODE);
        foreach (self::PRIVADO as $marker) {
            $this->assertStringNotContainsString($marker, $json, "La vista previa no debe llevar {$marker}");
        }

        // Mismo contenido que la cuenta del paciente (la lista de consultas del paciente viaja envuelta en `data`).
        $paciente = $this->portalProps($comoPaciente);
        $medico = $this->portalProps($comoMedico);
        $unwrap = fn ($v) => is_array($v) && array_key_exists('data', $v) ? $v['data'] : $v;
        $this->assertEquals($unwrap($paciente['expediente']['consultations']), $unwrap($medico['expediente']['consultations']));
        $this->assertEquals($unwrap($paciente['recent_consultations']), $unwrap($medico['recent_consultations']));
        foreach (['prescriptions', 'lab_results', 'radiology_uploads', 'biosignals', 'antecedents', 'allergies', 'insurances', 'shared_files'] as $key) {
            $this->assertEquals($paciente['expediente'][$key], $medico['expediente'][$key], "expediente.{$key} difiere entre paciente y vista previa");
        }
    }

    public function test_la_vista_previa_no_lista_adjuntos_internos_del_medico(): void
    {
        $consultation = Consultation::where('patient_id', $this->patient->id)->firstOrFail();
        $interno = ConsultationFile::create(['consultation_id' => $consultation->id, 'file_path' => 'consultations/interno.pdf',
            'file_name' => 'nota-interna.pdf', 'file_type' => 'application/pdf', 'file_size' => 8, 'uploaded_by_user_id' => $this->doctorUser->id]);
        $visible = ConsultationFile::create(['consultation_id' => $consultation->id, 'file_path' => 'consultations/indicaciones.pdf',
            'file_name' => 'indicaciones.pdf', 'file_type' => 'application/pdf', 'file_size' => 8, 'uploaded_by_user_id' => $this->doctorUser->id,
            'patient_visible' => true]);

        foreach ([[$this->doctorUser, route('v2.portal.patient.summary', $this->patient->id)], [$this->patientUser, route('v2.portal.index')]] as [$user, $url]) {
            $this->actingAs($user)->get($url)->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->has('expediente.shared_files', 1)
                    ->where('expediente.shared_files.0.id', $visible->id));
        }

        // El médico sigue viendo todos sus adjuntos en la lista de documentos del paciente.
        $this->actingAs($this->doctorUser)->get(route('v2.portal.patient.documents', $this->patient->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('documents', 2)
                ->where('documents', fn ($docs) => collect($docs)->pluck('id')->contains($interno->id)));
    }

    public function test_el_rol_medico_sin_acento_tambien_ve_la_vista_previa(): void
    {
        $sinAcento = $this->doctorIn($this->org, 'Medico');
        $this->patient->doctors()->attach($sinAcento->id, ['role' => 'consultant', 'access_granted_at' => now()]);

        $this->actingAs($sinAcento)->get(route('v2.portal.patient.summary', $this->patient->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('expediente.consultations.0.vital_signs.pulse', 72)
                ->missing('expediente.consultations.0.error'));
    }

    public function test_un_medico_sin_acceso_al_paciente_no_ve_la_vista_previa(): void
    {
        $colega = $this->doctorIn($this->org, 'Médico');
        $res = $this->actingAs($colega)->get(route('v2.portal.patient.summary', $this->patient->id));
        $this->assertContains($res->status(), [403, 404]);

        $otra = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $res = $this->actingAs($this->doctorIn($otra, 'Médico'))->get(route('v2.portal.patient.summary', $this->patient->id));
        $this->assertContains($res->status(), [403, 404]);

        // El paciente no puede usar la ruta del médico para ver a otro paciente.
        $otro = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctorUser->id]);
        $res = $this->actingAs($this->patientUser)->get(route('v2.portal.patient.summary', $otro->id));
        $this->assertContains($res->status(), [403, 404]);
    }
}
