<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\RadiologyUpload;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Todas las rutas /imaging/* (Google Healthcare) exigían solo sesión + correo verificado: cualquier médico
 * consultaba, sincronizaba a FHIR o subía estudios de cualquier paciente. Ahora piden ver al paciente (regla
 * del expediente) y responden el mismo 404 si el paciente es ajeno o no existe. Google va simulado; datos
 * ficticios.
 */
class ImagingRoutesAccessTest extends TestCase
{
    use RefreshDatabase;

    private const STUDY = '1.2.826.0.1.3680043.10.999.7';

    private const SERIES = '1.2.826.0.1.3680043.10.999.7.1';

    private const SOP = '1.2.826.0.1.3680043.10.999.7.1.1';

    private User $owner;

    private User $outsider;

    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        config([
            'services.google_healthcare.project_id' => 'proyecto-ficticio',
            'services.google_healthcare.dataset' => 'dataset-ficticio',
            'services.google_healthcare.dicom_store' => 'store-ficticio',
            // Aquí se prueba el ACCESO con las escrituras encendidas (comportamiento previo); la bandera
            // apagada (default) la cubre HealthcareWritesFlagTest.
            'services.google_healthcare.write_enabled' => true,
        ]);

        $org = Organization::create(['name' => 'Clínica Ficticia', 'slug' => 'clinica-ficticia', 'status' => 'active']);
        $this->owner = $this->doctor($org);
        $this->outsider = $this->doctor($org);
        $this->patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $this->owner->id]);
        $this->patient->doctors()->attach($this->owner->id, ['role' => 'owner', 'access_granted_at' => now()]);

        RadiologyUpload::create([
            'organization_id' => $org->id, 'patient_id' => $this->patient->id, 'uploaded_by_user_id' => $this->owner->id,
            'upload_uuid' => (string) Str::uuid(), 'status' => 'completed', 'original_name' => 'hc.zip',
            'mime_type' => 'application/zip', 'size_bytes' => 1, 'total_chunks' => 1, 'uploaded_chunks' => 1,
            'studies_json' => [['study_instance_uid' => self::STUDY, 'source' => 'healthcare']],
        ]);

        $this->mock(GoogleHealthcareService::class, function ($m) {
            $m->shouldReceive('searchDicomStudies')->andReturn([['study_instance_uid' => self::STUDY]]);
            $m->shouldReceive('getSeriesForStudy')->andReturn([['series_instance_uid' => self::SERIES]]);
            $m->shouldReceive('getInstancesForSeries')->andReturn([['sop_instance_uid' => self::SOP]]);
            $m->shouldReceive('getWadoRsUrl')->andReturn('https://hc.ficticio/dicomWeb/instancia');
            $m->shouldReceive('getAccessToken')->andReturn('token-ficticio');
            $m->shouldReceive('syncPatientToFhir')->andReturn(['success' => true, 'operation' => 'created', 'fhir_id' => 'fhir-ficticio']);
            $m->shouldReceive('uploadDicomInstance')->andReturn(['study_uid' => self::STUDY, 'series_uid' => self::SERIES, 'instance_uid' => self::SOP]);
        });
        Http::fake(['hc.ficticio/*' => Http::response('DICM-ficticio', 200, ['Content-Type' => 'application/dicom'])]);
    }

    private function doctor(Organization $org): User
    {
        $user = User::factory()->create(['current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true]);
        $user->assignRole('Médico');
        $user->organizations()->attach($org->id);

        return $user;
    }

    /** @return array<string, array{0: string, 1: string, 2: array}> método, URL, datos */
    private function routes(int $patientId): array
    {
        $uids = 'study_uid='.self::STUDY.'&series_uid='.self::SERIES.'&instance_uid='.self::SOP;

        return [
            'studies-by-patient' => ['GET', "/imaging/patient/{$patientId}", []],
            'series' => ['GET', '/imaging/studies/'.self::STUDY."/series?patient_id={$patientId}", []],
            'instances' => ['GET', '/imaging/studies/'.self::STUDY.'/series/'.self::SERIES."/instances?patient_id={$patientId}", []],
            'proxy-dicom' => ['GET', "/imaging/proxy-dicom?{$uids}&patient_id={$patientId}", []],
            'wado-url' => ['GET', "/imaging/wado-url?{$uids}&patient_id={$patientId}", []],
            'sync-patient' => ['POST', "/imaging/sync-patient/{$patientId}", []],
            'upload' => ['POST', '/imaging/upload', ['patient_id' => $patientId]],
        ];
    }

    private function hit(string $method, string $url, array $data): \Illuminate\Testing\TestResponse
    {
        if ($url === '/imaging/upload') {
            $dicom = str_repeat("\0", 128).'DICM'.str_repeat("\0", 64);
            $data += [
                'dicom_file' => UploadedFile::fake()->createWithContent('ficticio.dcm', $dicom),
                'file' => UploadedFile::fake()->createWithContent('ficticio.dcm', $dicom),
            ];
        }

        return $method === 'GET' ? $this->get($url, ['Accept' => 'application/json']) : $this->post($url, $data, ['Accept' => 'application/json']);
    }

    public function test_owner_reaches_every_imaging_route(): void
    {
        $this->actingAs($this->owner);

        foreach ($this->routes($this->patient->id) as $name => [$method, $url, $data]) {
            $this->assertSame(200, $this->hit($method, $url, $data)->getStatusCode(), "El dueño debe entrar a {$name}");
        }
    }

    public function test_doctor_without_access_gets_404_everywhere_like_a_missing_patient(): void
    {
        $this->actingAs($this->outsider);

        foreach ($this->routes($this->patient->id) as $name => [$method, $url, $data]) {
            $this->assertSame(404, $this->hit($method, $url, $data)->getStatusCode(), "Paciente ajeno en {$name} debe dar 404");
        }
        // Paciente inexistente: el mismo 404 (antes la validación exists respondía 422 y delataba qué ids existen).
        foreach ($this->routes(999999) as $name => [$method, $url, $data]) {
            $this->assertSame(404, $this->hit($method, $url, $data)->getStatusCode(), "Paciente inexistente en {$name} debe dar 404");
        }
    }

    public function test_owner_cannot_borrow_another_patients_study_with_his_own_patient_id(): void
    {
        $own = Patient::factory()->create(['organization_id' => $this->patient->organization_id, 'created_by_user_id' => $this->owner->id]);
        $own->doctors()->attach($this->owner->id, ['role' => 'owner', 'access_granted_at' => now()]);

        // El estudio es de $this->patient, no de $own: patient_id propio no abre un estudio ajeno.
        $this->actingAs($this->owner)
            ->getJson('/imaging/studies/'.self::STUDY."/series?patient_id={$own->id}")
            ->assertNotFound();
    }
}
