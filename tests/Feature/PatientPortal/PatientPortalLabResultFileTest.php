<?php

namespace Tests\Feature\PatientPortal;

use App\Models\ClinicalResult;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientRecordView;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Portal fase 1 (2026-11-09): los resultados de laboratorio llegaban al portal sin enlace a su archivo (no se cargaba
 * la relación `file`) y, para los heredados del sistema anterior, con uno que daba 403 al paciente.
 */
class PatientPortalLabResultFileTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $doctor;

    private User $patientUser;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => null]);
        Storage::fake('public');
        Storage::fake('local');
        Storage::fake('legacy_v1');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Super Admin', 'Administrador'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        $this->withoutMiddleware(\App\Http\Middleware\EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org Lab', 'slug' => 'org-lab-'.uniqid(), 'status' => 'active']);
        $this->doctor = $this->doctorIn($this->org);
        [$this->patient, $this->patientUser] = $this->patientWithAccount();
    }

    private function doctorIn(Organization $org): User
    {
        $u = User::factory()->create(['current_organization_id' => $org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $u->assignRole('Médico');
        $u->organizations()->attach($org->id);

        return $u;
    }

    /** @return array{0: Patient, 1: User} */
    private function patientWithAccount(array $attrs = []): array
    {
        $account = User::factory()->create(['current_organization_id' => $this->org->id, 'is_active' => true, 'is_onboarding_complete' => true]);
        $account->assignRole('Paciente');
        $patient = Patient::factory()->create($attrs + ['organization_id' => $this->org->id, 'user_id' => $account->id,
            'created_by_user_id' => $this->doctor->id]);
        $patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);

        return [$patient, $account];
    }

    private function resultWithFile(string $disk, string $path, string $name = 'biometria.pdf'): ClinicalResult
    {
        Storage::disk($disk)->put($path, '%PDF-1.4 resultado de prueba');
        $stored = StoredFile::create(['uploaded_by_user_id' => $this->doctor->id, 'disk' => $disk, 'path' => $path,
            'original_name' => $name, 'mime_type' => 'application/pdf', 'size_bytes' => 28]);

        return ClinicalResult::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'title' => 'Biometría hemática', 'file_id' => $stored->id, 'created_by_user_id' => $this->doctor->id]);
    }

    public function test_el_portal_entrega_un_enlace_por_resultado_con_archivo_y_el_paciente_lo_abre(): void
    {
        $conArchivo = $this->resultWithFile('public', 'clinical-results/biometria.pdf');
        ClinicalResult::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'title' => 'Glucosa',
            'result_text' => '92 mg/dL', 'created_by_user_id' => $this->doctor->id])->forceFill(['created_at' => now()->subDay()])->save();

        $url = route('v2.portal.results.file', $conArchivo->id);
        $this->actingAs($this->patientUser)->get(route('portal.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('expediente.lab_results', 2)
                ->where('expediente.lab_results.0.file_url', $url)
                ->where('expediente.lab_results.1.file_url', null));

        $res = $this->get($url);
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF-1.4 resultado de prueba', $res->streamedContent());
        $this->assertStringContainsString('inline; filename="biometria.pdf"', (string) $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame(1, PatientRecordView::where('patient_id', $this->patient->id)->where('action', 'view_file')->count());
    }

    public function test_sirve_tambien_archivos_del_disco_privado_y_los_heredados(): void
    {
        $privado = $this->resultWithFile('local', 'clinical-results/privado.pdf');
        $this->actingAs($this->patientUser)->get(route('v2.portal.results.file', $privado->id))->assertOk();

        $this->patient->forceFill(['legacy_id' => 9001])->save();
        Storage::disk('legacy_v1')->put('archivos/9001/abc123', '%PDF-1.4 heredado');
        $heredado = ClinicalResult::create(['organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'title' => 'Química sanguínea — quimica.pdf', 'legacy_filename' => 'abc123', 'created_by_user_id' => $this->doctor->id]);

        $res = $this->get(route('v2.portal.results.file', $heredado->id));
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF-1.4 heredado', $res->streamedContent());

        $this->get(route('portal.index'))->assertInertia(fn (Assert $page) => $page
            ->where('expediente.lab_results', fn ($rows) => collect($rows)->firstWhere('id', $heredado->id)['file_url']
                === route('v2.portal.results.file', $heredado->id)));
    }

    public function test_nadie_mas_abre_el_archivo_y_no_se_distingue_de_inexistente(): void
    {
        $result = $this->resultWithFile('public', 'clinical-results/biometria.pdf');
        $url = route('v2.portal.results.file', $result->id);

        $this->get($url)->assertRedirect();

        [, $otroPaciente] = $this->patientWithAccount();
        $this->actingAs($otroPaciente)->get($url)->assertNotFound();

        $otra = Organization::create(['name' => 'Otra', 'slug' => 'otra-'.uniqid(), 'status' => 'active']);
        $this->actingAs($this->doctorIn($otra))->get($url)->assertNotFound();
        $this->actingAs($this->doctorIn($this->org))->get($url)->assertNotFound();

        $this->actingAs($this->patientUser)->get(route('v2.portal.results.file', 999999))->assertNotFound();

        // El médico tratante sí (vista previa del portal).
        $this->actingAs($this->doctor)->get($url)->assertOk();

        // Resultado borrado por el médico: deja de servirse.
        $result->delete();
        $this->actingAs($this->patientUser)->get($url)->assertNotFound();
    }
}
