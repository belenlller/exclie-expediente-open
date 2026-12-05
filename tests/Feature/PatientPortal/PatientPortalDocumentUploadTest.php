<?php

namespace Tests\Feature\PatientPortal;

use App\Domain\Privacy\Services\PatientRecordCopyBuilder;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Portal fase 1 (2026-11-09): la subida de documentos del paciente fallaba siempre porque `consultation_id` era
 * obligatorio y el formulario no lo pide. Ahora es opcional y el archivo queda ligado al expediente.
 */
class PatientPortalDocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctorUser;

    private Doctor $doctor;

    private User $patientUser;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        Storage::fake('public');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Super Admin', 'Administrador'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->withoutMiddleware(\App\Http\Middleware\EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org Docs', 'slug' => 'org-docs-'.uniqid(), 'status' => 'active']);
        $this->doctorUser = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $this->doctorUser->assignRole('Médico');
        $this->doctorUser->organizations()->attach($this->org->id);
        $this->doctor = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctorUser->id]);
        [$this->patient, $this->patientUser] = $this->patientWithAccount();
    }

    /** @return array{0: Patient, 1: User} */
    private function patientWithAccount(): array
    {
        $account = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $account->assignRole('Paciente');
        $patient = Patient::factory()->create(['organization_id' => $this->org->id, 'user_id' => $account->id, 'created_by_user_id' => $this->doctorUser->id]);
        $patient->doctors()->attach($this->doctorUser->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return [$patient, $account];
    }

    private function consultationFor(Patient $patient): Consultation
    {
        return Consultation::create(['organization_id' => $this->org->id, 'patient_id' => $patient->id, 'doctor_id' => $this->doctor->id,
            'consulted_at' => now(), 'visit_kind' => 'PRIMERA_VEZ', 'created_by_user_id' => $this->doctorUser->id]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'category' => 'resultado_lab',
            'description' => 'Biometría de laboratorio externo',
            'document_date' => '2026-11-01',
            'file' => UploadedFile::fake()->create('biometria.pdf', 120, 'application/pdf'),
        ];
    }

    public function test_el_paciente_sube_un_documento_sin_consulta_y_queda_en_su_expediente(): void
    {
        // Así lo envía el formulario del portal: consultation_id vacío.
        $this->actingAs($this->patientUser)->from(route('v2.portal.documents'))
            ->post(route('portal.documents.upload'), $this->payload(['consultation_id' => '']))
            ->assertRedirect(route('v2.portal.documents'))
            ->assertSessionHasNoErrors();

        $file = ConsultationFile::sole();
        $this->assertNull($file->consultation_id);
        $this->assertSame($this->patient->id, (int) $file->patient_id);
        $this->assertTrue((bool) $file->uploaded_by_patient);
        $this->assertSame($this->patientUser->id, (int) $file->uploaded_by_user_id);
        $this->assertSame('resultado_lab', $file->category);
        $this->assertStringStartsWith("patient-uploads/{$this->patient->id}/", $file->file_path);
        Storage::disk('public')->assertExists($file->file_path);

        // Aparece en «Mis documentos» y cuenta en el inicio del portal.
        $this->get(route('v2.portal.documents'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('documents', 1)
                ->where('documents.0.id', $file->id)
                ->where('documents.0.uploaded_by_patient', fn ($v) => (bool) $v === true)
                ->where('documents.0.consultation_date', null));
        $this->get(route('portal.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('stats.pending_lab_results', 1));

        // El paciente abre su archivo; otro paciente del mismo médico no.
        $this->get('/storage/'.$file->file_path)->assertOk();
        [, $otro] = $this->patientWithAccount();
        $this->actingAs($otro)->get('/storage/'.$file->file_path)->assertNotFound();
        $this->get(route('v2.portal.documents'))->assertInertia(fn (Assert $page) => $page->has('documents', 0));

        // El médico tratante lo ve en la vista de documentos del paciente y lo abre.
        $this->actingAs($this->doctorUser)->get(route('v2.portal.patient.documents', $this->patient->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('documents', 1)->where('documents.0.id', $file->id));
        $this->get('/storage/'.$file->file_path)->assertOk();

        // Y entra en «Mi copia».
        $copia = collect(app(PatientRecordCopyBuilder::class)->results($this->patient));
        $this->assertTrue($copia->contains(fn ($r) => $r['kind'] === 'file' && $r['id'] === $file->id));
    }

    public function test_con_consulta_propia_sigue_funcionando_y_con_consulta_ajena_se_rechaza(): void
    {
        $propia = $this->consultationFor($this->patient);
        $this->actingAs($this->patientUser)->post(route('portal.documents.upload'), $this->payload(['consultation_id' => $propia->id]))
            ->assertRedirect()->assertSessionHasNoErrors();
        $file = ConsultationFile::sole();
        $this->assertSame($propia->id, (int) $file->consultation_id);
        $this->assertSame($this->patient->id, (int) $file->patient_id);

        [$otroPaciente] = $this->patientWithAccount();
        $ajena = $this->consultationFor($otroPaciente);
        $this->actingAs($this->patientUser)->post(route('portal.documents.upload'), $this->payload(['consultation_id' => $ajena->id]))
            ->assertNotFound(); // la consulta ajena ni siquiera es visible para esta cuenta
        $this->assertSame(1, ConsultationFile::count());
    }

    public function test_solo_pacientes_con_expediente_y_solo_categorias_y_tipos_permitidos(): void
    {
        // Un médico no sube por esta ruta.
        $this->actingAs($this->doctorUser)->post(route('portal.documents.upload'), $this->payload())->assertForbidden();

        // Paciente sin expediente ligado.
        $sinExpediente = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true,
            'is_onboarding_complete' => true, 'account_type' => User::ACCOUNT_PATIENT]);
        $sinExpediente->assignRole('Paciente');
        $this->actingAs($sinExpediente)->post(route('portal.documents.upload'), $this->payload())->assertNotFound();

        // El paciente no puede subir «recetas» ni ejecutables.
        $this->actingAs($this->patientUser)->post(route('portal.documents.upload'), $this->payload(['category' => 'receta']))
            ->assertSessionHasErrors('category');
        $this->post(route('portal.documents.upload'), $this->payload(['file' => UploadedFile::fake()->create('script.php', 4, 'text/x-php')]))
            ->assertSessionHasErrors('file');

        $this->assertSame(0, ConsultationFile::count());
    }
}
