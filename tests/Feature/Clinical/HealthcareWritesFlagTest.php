<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Exceptions\HealthcareWritesDisabledException;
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
 * Decisión de producto (2026-11-09): no se manda PHI a Google mientras sea reserva. Con
 * services.google_healthcare.write_enabled apagado (default) /imaging/upload (STOW-RS) y /imaging/sync-patient
 * (FHIR) responden 409 sin tocar Google, después de verificar el acceso (ajeno/inexistente siguen en 404).
 * Encendido, se comportan como antes. La LECTURA de estudios que ya viven en Google no cambia. Datos ficticios.
 */
class HealthcareWritesFlagTest extends TestCase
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
            'services.google_healthcare.location' => 'us-central1',
            'services.google_healthcare.dataset' => 'dataset-ficticio',
            'services.google_healthcare.dicom_store' => 'store-ficticio',
            'services.google_healthcare.fhir_store' => 'fhir-ficticio',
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
    }

    private function doctor(Organization $org): User
    {
        $user = User::factory()->create(['current_organization_id' => $org->id, 'is_onboarding_complete' => true, 'is_active' => true]);
        $user->assignRole('Médico');
        $user->organizations()->attach($org->id);

        return $user;
    }

    private function upload(int $patientId): \Illuminate\Testing\TestResponse
    {
        $dicom = str_repeat("\0", 128).'DICM'.str_repeat("\0", 64);

        return $this->post('/imaging/upload', [
            'patient_id' => $patientId,
            'dicom_file' => UploadedFile::fake()->createWithContent('ficticio.dcm', $dicom),
            'file' => UploadedFile::fake()->createWithContent('ficticio.dcm', $dicom),
        ], ['Accept' => 'application/json']);
    }

    private function sync(int $patientId): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/imaging/sync-patient/{$patientId}");
    }

    public function test_flag_is_off_by_default(): void
    {
        $this->assertFalse(GoogleHealthcareService::writeEnabled());
    }

    public function test_with_writes_off_upload_and_sync_answer_409_without_calling_google(): void
    {
        $this->mock(GoogleHealthcareService::class, function ($m) {
            $m->shouldNotReceive('uploadDicomInstance');
            $m->shouldNotReceive('syncPatientToFhir');
            $m->shouldNotReceive('getAccessToken');
        });
        Http::fake();

        $this->actingAs($this->owner);
        $this->upload($this->patient->id)->assertStatus(409)->assertJsonPath('error', HealthcareWritesDisabledException::MESSAGE);
        $this->sync($this->patient->id)->assertStatus(409)->assertJsonPath('error', HealthcareWritesDisabledException::MESSAGE);

        // Primero el acceso: el 409 no delata pacientes ajenos ni inexistentes.
        $this->actingAs($this->outsider);
        $this->upload($this->patient->id)->assertNotFound();
        $this->sync($this->patient->id)->assertNotFound();
        $this->upload(999999)->assertNotFound();
        $this->sync(999999)->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_with_writes_on_upload_and_sync_behave_as_before(): void
    {
        config(['services.google_healthcare.write_enabled' => true]);
        $this->mock(GoogleHealthcareService::class, function ($m) {
            $m->shouldReceive('uploadDicomInstance')->once()->andReturn(['study_uid' => self::STUDY, 'series_uid' => self::SERIES, 'instance_uid' => self::SOP]);
            $m->shouldReceive('syncPatientToFhir')->once()->andReturn(['success' => true, 'operation' => 'created', 'fhir_id' => 'fhir-ficticio']);
        });

        $this->actingAs($this->owner);
        $this->upload($this->patient->id)->assertOk()->assertJsonPath('study_uid', self::STUDY);
        $this->sync($this->patient->id)->assertOk()->assertJsonPath('fhir_id', 'fhir-ficticio');
    }

    public function test_reading_studies_that_live_only_in_google_still_works_with_writes_off(): void
    {
        $this->mock(GoogleHealthcareService::class, function ($m) {
            $m->shouldReceive('getAccessToken')->andReturn('token-ficticio');
            $m->shouldReceive('getDicomWebBaseUrl')->andReturn('https://hc.ficticio/dicomWeb');
            $m->shouldReceive('getSeriesForStudy')->andReturn([['series_instance_uid' => self::SERIES]]);
            $m->shouldReceive('getWadoRsUrl')->andReturn('https://hc.ficticio/dicomWeb/instancia');
            $m->shouldNotReceive('uploadDicomInstance');
            $m->shouldNotReceive('syncPatientToFhir');
        });
        Http::fake(['hc.ficticio/*' => Http::response('[]', 200, ['Content-Type' => 'application/dicom+json'])]);

        $this->actingAs($this->owner);
        $this->get('/api/dicomweb/studies/'.self::STUDY.'/series')->assertOk();
        $this->getJson('/imaging/studies/'.self::STUDY."/series?patient_id={$this->patient->id}")->assertOk()->assertJsonPath('total', 1);
        $this->assertSame(200, $this->get('/imaging/proxy-dicom?study_uid='.self::STUDY.'&series_uid='.self::SERIES
            .'&instance_uid='.self::SOP."&patient_id={$this->patient->id}")->getStatusCode());
    }

    public function test_the_service_itself_refuses_to_write_when_off(): void
    {
        Http::fake();
        $service = new GoogleHealthcareService;

        foreach ([fn () => $service->uploadDicomInstance('/no/existe.dcm'), fn () => $service->syncPatientToFhir($this->patient)] as $write) {
            try {
                $write();
                $this->fail('Con la copia apagada el servicio no debe escribir en Google.');
            } catch (HealthcareWritesDisabledException $e) {
                $this->assertSame(HealthcareWritesDisabledException::MESSAGE, $e->getMessage());
            }
        }
        Http::assertNothingSent();
    }
}
