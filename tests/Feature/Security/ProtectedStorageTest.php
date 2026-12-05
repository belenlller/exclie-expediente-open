<?php

namespace Tests\Feature\Security;

use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientRecordView;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * P0 2026-11-02: storage/app/public (fotos clínicas, resultados, bioseñales) se servía por el enlace
 * public/storage sin sesión. Ahora /storage/{path} exige sesión y autoriza por paciente.
 */
class ProtectedStorageTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        Storage::fake('public');
        foreach (['Super Admin', 'Administrador', 'Médico', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = $this->doctorIn($this->org);
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id,
            'profile_photo_path' => 'patient-photos/foto.jpg']);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        Storage::disk('public')->put('patient-photos/foto.jpg', 'jpg');
        Storage::disk('public')->put("clinical_photos/{$this->patient->id}/herida.jpg", 'jpg');
        Storage::disk('public')->put('consultations/nota.pdf', '%PDF-1.4');
        Storage::disk('public')->put('clinical-results/lab.pdf', '%PDF-1.4');
        Storage::disk('public')->put('doctor-logos/logo.png', 'png');
        Storage::disk('public')->put('uploads/privado.pdf', '%PDF-1.4');
    }

    private function doctorIn(Organization $org): User
    {
        $u = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $org->id]);
        $u->assignRole('Médico');
        $u->organizations()->attach($org->id);

        return $u;
    }

    public function test_sin_sesion_no_se_sirve_nada(): void
    {
        $this->get('/storage/patient-photos/foto.jpg')->assertRedirect();
        $this->getJson('/storage/patient-photos/foto.jpg')->assertUnauthorized();
        $this->get("/storage/clinical_photos/{$this->patient->id}/herida.jpg")->assertRedirect();
    }

    public function test_el_medico_con_acceso_ve_los_archivos_de_su_paciente_con_cabeceras_privadas(): void
    {
        $res = $this->actingAs($this->doctor)->get('/storage/patient-photos/foto.jpg');

        $res->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $cache = (string) $res->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringNotContainsString('public', $cache, 'nunca cacheable por intermediarios');
        $this->assertStringContainsString('inline', $res->headers->get('Content-Disposition'));

        $this->get("/storage/clinical_photos/{$this->patient->id}/herida.jpg")->assertOk();
        $this->assertSame(1, PatientRecordView::where('patient_id', $this->patient->id)->where('action', 'view_file')->count(),
            'una lectura por usuario y paciente, no una por imagen');
    }

    public function test_un_medico_de_otra_organizacion_no_ve_nada_y_nada_lo_distingue_de_inexistente(): void
    {
        $otra = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $ajeno = $this->doctorIn($otra);

        $this->actingAs($ajeno)->get('/storage/patient-photos/foto.jpg')->assertNotFound();
        $this->get("/storage/clinical_photos/{$this->patient->id}/herida.jpg")->assertNotFound();
        $this->get('/storage/patient-photos/no-existe.jpg')->assertNotFound();
        $this->assertSame(0, PatientRecordView::where('user_id', $ajeno->id)->count());
    }

    public function test_el_propio_paciente_ve_su_foto_desde_el_portal(): void
    {
        $cuenta = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id,
            'account_type' => User::ACCOUNT_PATIENT]);
        $cuenta->assignRole('Paciente');
        $this->patient->forceFill(['user_id' => $cuenta->id])->save();
        // La reaceptación del aviso (portal nuevo) se prueba aparte; aquí solo la autorización del archivo.
        $this->withoutMiddleware(\App\Http\Middleware\EnsureLegalDocumentsAccepted::class);

        $this->actingAs($cuenta)->get('/storage/patient-photos/foto.jpg')->assertOk();

        $otro = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        Storage::disk('public')->put("clinical_photos/{$otro->id}/x.jpg", 'jpg');
        $this->get("/storage/clinical_photos/{$otro->id}/x.jpg")->assertNotFound();
    }

    public function test_archivos_sin_paciente_en_la_ruta_se_resuelven_por_la_base(): void
    {
        $consulta = Consultation::factory()->create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'doctor_id' => \App\Models\Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->doctor->id])->id,
            'created_by_user_id' => $this->doctor->id]);
        ConsultationFile::create(['consultation_id' => $consulta->id, 'file_path' => 'consultations/nota.pdf', 'file_name' => 'nota.pdf',
            'file_type' => 'application/pdf', 'file_size' => 8]);
        $stored = StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => 'public', 'path' => 'clinical-results/lab.pdf',
            'original_name' => 'lab.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 8]);
        ClinicalResult::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'title' => 'BH', 'file_id' => $stored->id,
            'created_by_user_id' => $this->doctor->id]);

        $this->actingAs($this->doctor)->get('/storage/consultations/nota.pdf')->assertOk();
        $this->get('/storage/clinical-results/lab.pdf')->assertOk();

        $otra = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $this->actingAs($this->doctorIn($otra))->get('/storage/consultations/nota.pdf')->assertNotFound();
        $this->get('/storage/clinical-results/lab.pdf')->assertNotFound();
    }

    public function test_material_del_consultorio_y_subidas_propias(): void
    {
        StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => 'public', 'path' => 'uploads/privado.pdf',
            'original_name' => 'privado.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 8]);
        $otra = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $ajeno = $this->doctorIn($otra);

        $this->actingAs($ajeno)->get('/storage/doctor-logos/logo.png')->assertOk();
        $this->get('/storage/uploads/privado.pdf')->assertNotFound();
        $this->actingAs($this->doctor)->get('/storage/uploads/privado.pdf')->assertOk();
    }

    public function test_rutas_raras_no_pasan(): void
    {
        $this->actingAs($this->doctor);
        $this->get('/storage/../.env')->assertNotFound();
        $this->get('/storage/patient-photos/..%2F..%2F.env')->assertNotFound();
        $this->get('/storage/sin-carpeta.jpg')->assertNotFound();
    }
}
