<?php

namespace Tests\Feature\Clinical;

use App\Domain\Clinical\Actions\GenerateRadiologyReportAction;
use App\Domain\Clinical\DTOs\GenerateRadiologyReportDTO;
use App\Domain\Clinical\Services\DicomImagePreprocessor;
use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Domain\Clinical\Services\LocalDicomService;
use App\Domain\Clinical\Services\MedGemmaRadiologyService;
use App\Jobs\ProcessRadiologyChunkUpload;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ReflectionMethod;
use Tests\Feature\Clinical\Concerns\BuildsSyntheticDicom;
use Tests\TestCase;

/**
 * Radiología tras la mudanza al servidor (2026-11-02):
 *  - la subida DICOM reconoce el disco gcs local (sin 'bucket') y no manda PHI a Google por defecto;
 *  - la interpretación con IA usa el ZIP real del paciente y nunca genera un informe sin imagen.
 * Sin base real: SQLite en memoria con solo la tabla stored_files. DICOM 100 % sintético (sin PHI).
 */
class RadiologyLocalServerTest extends TestCase
{
    use BuildsSyntheticDicom;

    private array $cleanup = [];

    protected function tearDown(): void
    {
        foreach ($this->cleanup as $dir) {
            File::deleteDirectory($dir);
        }
        parent::tearDown();
    }

    private function invoke(object $target, string $method, array $args = []): mixed
    {
        $m = new ReflectionMethod($target, $method);
        $m->setAccessible(true);

        return $m->invoke($target, ...$args);
    }

    public function test_upload_uses_the_local_gcs_disk_of_the_server(): void
    {
        $root = sys_get_temp_dir().'/rad-gcs-'.uniqid();
        $this->cleanup[] = $root;
        config(['filesystems.disks.gcs' => ['driver' => 'local', 'root' => $root, 'throw' => true]]);

        $this->assertSame('gcs', $this->invoke(new ProcessRadiologyChunkUpload(1), 'resolveRadiologyDisk'));
    }

    public function test_upload_falls_back_to_public_when_gcs_has_no_bucket_nor_root(): void
    {
        config(['filesystems.disks.gcs' => ['driver' => 'gcs', 'bucket' => '']]);

        $this->assertSame('public', $this->invoke(new ProcessRadiologyChunkUpload(1), 'resolveRadiologyDisk'));
    }

    public function test_stow_to_google_is_off_by_default_and_upload_ends_completed(): void
    {
        $this->assertFalse(GoogleHealthcareService::writeEnabled(), 'Sin GOOGLE_HC_WRITE_ENABLED no se manda PHI a Google.');

        config(['services.google_healthcare.write_enabled' => true]);
        $this->assertTrue(GoogleHealthcareService::writeEnabled());

        // ZIP en el disco gcs local y sin copia a Healthcare = subida completa (no partial_no_*).
        $status = $this->invoke(new ProcessRadiologyChunkUpload(1), 'resolveFinalStatus', [true, false, false]);
        $this->assertSame(RadiologyUpload::STATUS_COMPLETED, $status);
    }

    public function test_medgemma_refuses_to_report_without_images(): void
    {
        config([
            'services.medgemma.enabled' => true,
            'services.medgemma.mock_enabled' => false,
            'services.medgemma.project_id' => 'proyecto-prueba',
            'services.medgemma.endpoint_id' => 'endpoint-prueba',
            'services.medgemma.endpoint_27b_id' => '',
        ]);
        Http::fake();

        $result = (new MedGemmaRadiologyService)->generateReport('US', [], 'abdomen', 'dolor', '40', 'F');

        $this->assertFalse($result->success);
        $this->assertSame(MedGemmaRadiologyService::NO_IMAGES_MESSAGE, $result->error);
        Http::assertNothingSent();
    }

    public function test_ai_images_come_from_the_patient_zip_and_never_from_another_patient(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        Schema::create('stored_files', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('uploaded_by_user_id')->nullable();
            $t->string('disk', 32);
            $t->string('path', 512);
            $t->string('original_name', 255)->nullable();
            $t->string('mime_type', 128)->nullable();
            $t->unsignedBigInteger('size_bytes')->default(0);
            $t->timestamps();
            $t->softDeletes();
        });

        Storage::fake('gcs');
        $path = 'patients/7/radiology/dicom/sintetico.zip';
        Storage::disk('gcs')->put($path, $this->syntheticUsZip());
        $file = StoredFile::create(['disk' => 'gcs', 'path' => $path, 'original_name' => 'sintetico.zip', 'size_bytes' => 1]);
        $this->cleanup[] = storage_path('app/private/dicom-cache/'.$file->id);

        $series = app(LocalDicomService::class)->getStudyFilesBySeries('LOCAL-'.$file->id);
        $this->assertCount(1, $series);
        $this->assertSame('US', array_values($series)[0]['modality']);

        $action = app(GenerateRadiologyReportAction::class);

        $images = $this->invoke($action, 'studyImages', [$this->dto(patientId: 7, storedFileId: $file->id)]);
        $this->assertCount(1, $images, 'La IA debe recibir el cuadro del ultrasonido.');
        $this->assertSame("\x89PNG", substr((string) file_get_contents($images[0]), 0, 4));
        app(DicomImagePreprocessor::class)->cleanup($images);

        // Mismo stored_file pedido desde otro paciente: no se manda nada (y MedGemma se niega sin imagen).
        $this->assertSame([], $this->invoke($action, 'studyImages', [$this->dto(patientId: 8, storedFileId: $file->id)]));
        $this->assertSame([], $this->invoke($action, 'studyImages', [$this->dto(patientId: 7, storedFileId: null)]));
    }

    private function dto(int $patientId, ?int $storedFileId): GenerateRadiologyReportDTO
    {
        return new GenerateRadiologyReportDTO(1, $patientId, $storedFileId, null, 'LOCAL-'.$storedFileId, 'US', 'abdomen', null, null, null);
    }
}
