<?php

namespace Tests\Feature\PatientPortal;

use App\Domain\Privacy\Services\PatientRecordCopyBuilder;
use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Los adjuntos que el médico sube a una consulta son internos hasta que los marca como visibles
 * (consultation_files.patient_visible). El paciente solo ve y descarga los marcados y los que él subió; la
 * misma regla la aplican «Mis documentos», el resumen del portal, la copia del expediente y /storage.
 * La vista del médico no cambia. Datos ficticios.
 */
class PatientPortalDocumentsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $doctor;

    private User $patientUser;

    private Patient $patient;

    private string $prefijo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }
        // La reaceptación del aviso se prueba aparte; aquí solo la visibilidad de los adjuntos.
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $org = Organization::create(['name' => 'Demo Adjuntos', 'slug' => 'demo-adjuntos-portal', 'status' => 'active']);

        $this->doctor = User::factory()->create([
            'email' => 'medico-adjuntos@example.com', 'current_organization_id' => $org->id,
            'is_onboarding_complete' => true, 'is_active' => true,
        ]);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($org->id);

        $this->patientUser = User::factory()->create([
            'email' => 'paciente-adjuntos@example.com', 'current_organization_id' => $org->id,
            'is_active' => true, 'password_changed_at' => now(),
        ]);
        $this->patientUser->assignRole('Paciente');

        $this->patient = Patient::factory()->create([
            'organization_id' => $org->id, 'user_id' => $this->patientUser->id, 'created_by_user_id' => $this->doctor->id,
        ]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        $consulta = Consultation::factory()->create([
            'organization_id' => $org->id, 'patient_id' => $this->patient->id,
            'doctor_id' => Doctor::factory()->create(['organization_id' => $org->id, 'user_id' => $this->doctor->id])->id,
            'created_by_user_id' => $this->doctor->id,
        ]);

        $this->prefijo = "patients/{$this->patient->id}/consultations";
        $adjuntos = [
            ['consultations/interno-ficticio.pdf', []],
            // Carpeta que ya dice de quién es el archivo: la bandera debe mandar igual.
            ["{$this->prefijo}/interno-con-prefijo.pdf", []],
            ['consultations/visible-ficticio.pdf', ['patient_visible' => true]],
            ["patient-uploads/{$this->patient->id}/propio-ficticio.pdf", ['uploaded_by_patient' => true, 'uploaded_by_user_id' => $this->patientUser->id]],
        ];
        foreach ($adjuntos as [$path, $extra]) {
            Storage::disk('public')->put($path, '%PDF-1.4');
            ConsultationFile::create(array_merge([
                'consultation_id' => $consulta->id, 'file_path' => $path, 'file_name' => basename($path),
                'file_type' => 'application/pdf', 'file_size' => 8, 'uploaded_by_user_id' => $this->doctor->id,
            ], $extra));
        }
    }

    public function test_el_paciente_solo_ve_en_mis_documentos_lo_visible_y_lo_que_el_subio(): void
    {
        $response = $this->actingAs($this->patientUser)->get(route('portal.documents'));

        $response->assertOk();
        $response->assertDontSee('interno-ficticio.pdf');
        $response->assertDontSee('interno-con-prefijo.pdf');
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/PatientPortal/Documents')
            ->has('documents', 2)
            ->where('documents', fn ($docs) => collect($docs)->pluck('file_name')->sort()->values()->all()
                === ['propio-ficticio.pdf', 'visible-ficticio.pdf'])
        );

        // Resumen del portal: «archivos compartidos por tu médico» solo trae el marcado como visible.
        $this->get(route('portal.index'))
            ->assertOk()
            ->assertDontSee('interno-ficticio.pdf')
            ->assertInertia(fn (Assert $page) => $page
                ->has('expediente.shared_files', 1)
                ->where('expediente.shared_files.0.original_name', 'visible-ficticio.pdf')
            );
    }

    public function test_el_paciente_no_descarga_un_adjunto_interno_aunque_tenga_la_url(): void
    {
        $this->actingAs($this->patientUser);

        $this->get('/storage/consultations/interno-ficticio.pdf')->assertNotFound();
        $this->get("/storage/{$this->prefijo}/interno-con-prefijo.pdf")->assertNotFound();

        $this->get('/storage/consultations/visible-ficticio.pdf')->assertOk();
        $this->get("/storage/patient-uploads/{$this->patient->id}/propio-ficticio.pdf")->assertOk();
    }

    public function test_la_copia_del_expediente_del_paciente_no_incluye_adjuntos_internos(): void
    {
        $archivos = collect(app(PatientRecordCopyBuilder::class)->results($this->patient))
            ->where('kind', 'file')->pluck('file.name')->sort()->values()->all();

        $this->assertSame(['propio-ficticio.pdf', 'visible-ficticio.pdf'], $archivos);
    }

    public function test_la_vista_del_medico_no_cambia(): void
    {
        $this->actingAs($this->doctor);

        $this->get(route('portal.patient.documents', $this->patient->id))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('documents', 4)->where('isDoctor', true));

        $this->get('/storage/consultations/interno-ficticio.pdf')->assertOk();
        $this->get("/storage/{$this->prefijo}/interno-con-prefijo.pdf")->assertOk();
        $this->get('/storage/consultations/visible-ficticio.pdf')->assertOk();
    }

    public function test_un_adjunto_nuevo_nace_oculto_para_el_paciente(): void
    {
        $nuevo = ConsultationFile::create([
            'consultation_id' => Consultation::withoutGlobalScopes()->value('id'), 'file_path' => 'consultations/nuevo-ficticio.pdf',
            'file_name' => 'nuevo-ficticio.pdf', 'file_type' => 'application/pdf', 'file_size' => 8,
        ])->fresh();

        $this->assertFalse($nuevo->patient_visible);
        $this->assertFalse($nuevo->isVisibleToPatient());
    }
}
