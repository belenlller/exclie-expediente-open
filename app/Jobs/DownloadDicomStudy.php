<?php

namespace App\Jobs;

use App\Models\Patient;
use App\Models\StoredFile;
use App\Domain\Clinical\Services\PacsIntegrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DownloadDicomStudy implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 600; // 10 minutes

    protected $patientId;

    protected $pacsUrl;

    protected $requestedByUserId;

    public function __construct(int $patientId, string $pacsUrl, ?int $requestedByUserId = null)
    {
        $this->patientId = $patientId;
        $this->pacsUrl = $pacsUrl;
        $this->requestedByUserId = $requestedByUserId;
        $this->afterCommit = true;
    }

    public function handle(PacsIntegrationService $pacsService)
    {
        $patient = Patient::findOrFail($this->patientId);

        try {
            Log::info("Iniciando descarga DICOM para paciente {$patient->id}");

            $info = $pacsService->parseLink($this->pacsUrl);
            $fileName = "estudio_{$info['study_id']}.zip";
            $tempPath = "temp/{$fileName}";

            // Perform download (saves to local disk)
            $pacsService->downloadStudy($this->pacsUrl, $tempPath);

            // Move to final location (local -> configured storage)
            $disk = $this->resolveRadiologyDisk();
            $finalPath = "patients/{$patient->id}/radiology/dicom/{$fileName}";

            // Read from local temp and write to final disk
            Storage::disk($disk)->put($finalPath, Storage::disk('local')->get($tempPath));

            // Cleanup temp file
            Storage::disk('local')->delete($tempPath);

            $uploaderId = $this->requestedByUserId ?: $patient->created_by_user_id;
            if (! $uploaderId) {
                throw new \RuntimeException('No se pudo resolver uploaded_by_user_id para guardar estudio DICOM.');
            }

            // Register file metadata for radiology listing
            StoredFile::create([
                'uploaded_by_user_id' => $uploaderId,
                'disk' => $disk,
                'path' => $finalPath,
                'original_name' => $fileName,
                'mime_type' => 'application/zip',
                'size_bytes' => Storage::disk($disk)->size($finalPath),
            ]);

            Log::info("Descarga DICOM completada: {$finalPath}");

        } catch (\Exception $e) {
            Log::error('Error descargando DICOM: '.$e->getMessage());
            // Optionally notify user via notification system
        }
    }

    private function resolveRadiologyDisk(): string
    {
        try {
            $bucket = (string) config('filesystems.disks.gcs.bucket');

            if ($bucket !== '') {
                Storage::disk('gcs');

                return 'gcs';
            }
        } catch (\Throwable $e) {
            Log::warning('PACS Job: GCS no disponible, fallback a public', [
                'error' => $e->getMessage(),
            ]);
        }

        return 'public';
    }
}
