<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Clinical\Concerns\BuildsSyntheticDicom;
use Tests\TestCase;

/**
 * El visor DICOM (OHIF → /api/dicomweb) y el proxy de Healthcare (/imaging/*) solo sirven estudios de pacientes
 * que el usuario ve en el expediente. Antes: cualquier usuario con sesión abría cualquier stored_file por id,
 * consultaba LOCAL-<id> directo y reutilizaba el mapa UID→LOCAL global del caché. Todo con datos ficticios.
 */
class DicomStudyAccessTest extends TestCase
{
    use BuildsSyntheticDicom;
    use RefreshDatabase;

    private const STUDY = '1.2.826.0.1.3680043.10.999.1';

    private const SERIES = '1.2.826.0.1.3680043.10.999.1.1';

    private const SOP = '1.2.826.0.1.3680043.10.999.1.1.1';

    private const LEGACY_STUDY = '1.2.826.0.1.3680043.10.999.2';

    private const HC_STUDY = '1.2.826.0.1.3680043.10.999.7';

    private Organization $org;

    private User $owner;

    private User $outsider;

    private Patient $patient;

    private StoredFile $file;

    private array $cleanup = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente'] as $name) {
            Role::findOrCreate($name);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Clínica Ficticia', 'slug' => 'clinica-ficticia', 'status' => 'active']);
        $this->owner = $this->doctor();
        $this->outsider = $this->doctor();

        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->owner->id]);
        $this->patient->doctors()->attach($this->owner->id, ['role' => 'owner', 'access_granted_at' => now()]);

        Storage::fake('gcs');
        $path = "patients/{$this->patient->id}/radiology/dicom/".Str::uuid().'.zip';
        Storage::disk('gcs')->put($path, $this->syntheticUsZip(self::STUDY, self::SERIES, self::SOP));
        $this->file = StoredFile::create(['uploaded_by_user_id' => $this->owner->id, 'disk' => 'gcs', 'path' => $path, 'original_name' => 'us-ficticio.zip', 'size_bytes' => 1]);
        $this->cleanup[] = storage_path('app/private/dicom-cache/'.$this->file->id);
    }

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $dir) {
            File::deleteDirectory($dir);
        }
        parent::tearDown();
    }

    private function doctor(): User
    {
        $user = User::factory()->create([
            'current_organization_id' => $this->org->id, 'is_onboarding_complete' => true, 'is_active' => true,
        ]);
        $user->assignRole('Médico');
        $user->organizations()->attach($this->org->id);

        return $user;
    }

    /** @return array<string, string> Cada endpoint que OHIF pide para el estudio local. */
    private function viewerUrls(): array
    {
        $base = '/api/dicomweb/studies/'.self::STUDY;

        return [
            'qido-local' => '/api/dicomweb/studies?StudyInstanceUID=LOCAL-'.$this->file->id,
            'qido-uid' => '/api/dicomweb/studies?StudyInstanceUID='.self::STUDY,
            'series' => "{$base}/series",
            'instances' => "{$base}/series/".self::SERIES.'/instances',
            'study-metadata' => "{$base}/metadata",
            'series-metadata' => "{$base}/series/".self::SERIES.'/metadata',
            'frame' => "{$base}/series/".self::SERIES.'/instances/'.self::SOP.'/frames/1',
            'instance' => "{$base}/series/".self::SERIES.'/instances/'.self::SOP,
        ];
    }

    public function test_owner_opens_the_study_and_the_viewer_gets_every_piece(): void
    {
        $this->actingAs($this->owner);

        $this->getJson('/api/dicomweb/launch/LOCAL-'.$this->file->id)
            ->assertOk()
            ->assertJsonPath('study_instance_uid', self::STUDY)
            ->assertJsonPath('viewer_url', '/ohif/viewer/?StudyInstanceUIDs='.self::STUDY);
        // Forma vieja (solo el número) = LOCAL: el build de PROD la sigue mandando hasta recompilar.
        $this->getJson('/api/dicomweb/launch/'.$this->file->id)->assertOk();

        foreach ($this->viewerUrls() as $name => $url) {
            $this->get($url)->assertOk();
        }
        $this->getJson($this->viewerUrls()['series'])->assertJsonCount(1);
        $this->assertStringStartsWith('multipart/related', (string) $this->get($this->viewerUrls()['frame'])->headers->get('Content-Type'));

        // El mapa UID real → LOCAL es del usuario, no global.
        $this->assertSame('LOCAL-'.$this->file->id, Cache::get("dicomweb.uid.{$this->owner->id}.".self::STUDY));
        $this->assertNull(Cache::get('dicomweb.uid.'.self::STUDY));
    }

    public function test_doctor_without_access_gets_the_same_404_as_a_missing_study(): void
    {
        // El dueño abre el estudio: su mapa UID→LOCAL queda en caché.
        $this->actingAs($this->owner)->getJson('/api/dicomweb/launch/LOCAL-'.$this->file->id)->assertOk();

        $this->actingAs($this->outsider);
        $missing = $this->getJson('/api/dicomweb/launch/LOCAL-999999')->assertNotFound()->json();

        $this->getJson('/api/dicomweb/launch/LOCAL-'.$this->file->id)->assertNotFound()->assertExactJson($missing);
        $this->getJson('/api/dicomweb/launch/'.$this->file->id)->assertNotFound()->assertExactJson($missing);

        foreach ($this->viewerUrls() as $name => $url) {
            $this->get($url)->assertNotFound();
        }
        $this->assertNull(Cache::get("dicomweb.uid.{$this->outsider->id}.".self::STUDY));
    }

    public function test_expired_link_closes_the_viewer_even_with_the_uid_cached(): void
    {
        $this->actingAs($this->owner)->getJson('/api/dicomweb/launch/LOCAL-'.$this->file->id)->assertOk();
        $this->get($this->viewerUrls()['series'])->assertOk();

        $this->patient->doctors()->updateExistingPivot($this->owner->id, ['access_expires_at' => now()->subMinute()]);

        $this->get($this->viewerUrls()['series'])->assertNotFound();
        $this->get($this->viewerUrls()['frame'])->assertNotFound();
    }

    public function test_doctor_of_another_organization_with_a_link_still_gets_404(): void
    {
        $otherOrg = Organization::create(['name' => 'Otra Clínica', 'slug' => 'otra-clinica', 'status' => 'active']);
        $foreign = User::factory()->create(['current_organization_id' => $otherOrg->id, 'is_onboarding_complete' => true, 'is_active' => true]);
        $foreign->assignRole('Médico');
        $foreign->organizations()->attach($otherOrg->id);
        $this->patient->doctors()->attach($foreign->id, ['role' => 'guest', 'access_granted_at' => now()]);

        $this->actingAs($foreign)->getJson('/api/dicomweb/launch/LOCAL-'.$this->file->id)->assertNotFound();
    }

    public function test_legacy_study_opens_its_own_file(): void
    {
        Storage::fake('public');
        $doctorRow = Doctor::factory()->create(['organization_id' => $this->org->id, 'user_id' => $this->owner->id]);
        $consultation = Consultation::factory()->create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id,
            'doctor_id' => $doctorRow->id, 'created_by_user_id' => $this->owner->id,
        ]);
        Storage::disk('public')->put('legacy/us-ficticio.zip', $this->syntheticUsZip(self::LEGACY_STUDY, self::LEGACY_STUDY.'.1', self::LEGACY_STUDY.'.1.1'));
        $legacy = ConsultationFile::create([
            'consultation_id' => $consultation->id, 'file_path' => 'legacy/us-ficticio.zip',
            'file_name' => 'us-ficticio.zip', 'file_type' => 'application/zip', 'file_size' => 1,
        ]);
        $this->cleanup[] = storage_path('app/private/dicom-cache/legacy-'.$legacy->id);

        // Antes el expediente mandaba solo el número y se abría LOCAL-{n}: otro archivo.
        $this->actingAs($this->owner)->getJson('/api/dicomweb/launch/LEGACY-'.$legacy->id)
            ->assertOk()
            ->assertJsonPath('study_instance_uid', self::LEGACY_STUDY);

        $this->actingAs($this->outsider)->getJson('/api/dicomweb/launch/LEGACY-'.$legacy->id)->assertNotFound();
    }

    public function test_healthcare_study_is_proxied_only_for_whoever_sees_its_patient(): void
    {
        config([
            'services.google_healthcare.project_id' => 'proyecto-ficticio',
            'services.google_healthcare.dataset' => 'dataset-ficticio',
            'services.google_healthcare.dicom_store' => 'store-ficticio',
        ]);
        RadiologyUpload::create([
            'organization_id' => $this->org->id, 'patient_id' => $this->patient->id, 'uploaded_by_user_id' => $this->owner->id,
            'upload_uuid' => (string) Str::uuid(), 'status' => 'completed', 'original_name' => 'hc.zip',
            'mime_type' => 'application/zip', 'size_bytes' => 1, 'total_chunks' => 1, 'uploaded_chunks' => 1,
            'studies_json' => [['study_instance_uid' => self::HC_STUDY, 'source' => 'healthcare']],
        ]);
        $this->mock(GoogleHealthcareService::class, function ($m) {
            $m->shouldReceive('getAccessToken')->andReturn('token-ficticio');
            $m->shouldReceive('getDicomWebBaseUrl')->andReturn('https://hc.ficticio/dicomWeb');
            $m->shouldReceive('getSeriesForStudy')->andReturn([['series_instance_uid' => '9.9']]);
        });
        Http::fake(['hc.ficticio/*' => Http::response([['0020000E' => ['vr' => 'UI', 'Value' => ['9.9']]]], 200, ['Content-Type' => 'application/dicom+json'])]);

        $this->actingAs($this->owner)->get('/api/dicomweb/studies/'.self::HC_STUDY.'/series')->assertOk();
        $this->getJson('/imaging/studies/'.self::HC_STUDY.'/series?patient_id='.$this->patient->id)->assertOk()->assertJsonPath('total', 1);

        $this->actingAs($this->outsider)->get('/api/dicomweb/studies/'.self::HC_STUDY.'/series')->assertNotFound();
        $this->getJson('/imaging/studies/'.self::HC_STUDY.'/series?patient_id='.$this->patient->id)->assertNotFound();

        // Un UID que nadie subió nunca llega a Google.
        $this->actingAs($this->owner)->get('/api/dicomweb/studies/1.2.3.4.5/series')->assertNotFound();

        Http::assertSentCount(1);
    }
}
