<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\StoreBiosignalDTO;
use App\Jobs\ProcessBiosignalJob;
use App\Models\BiosignalStudy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

final class StoreBiosignalAction
{
    public function execute(StoreBiosignalDTO $dto): BiosignalStudy
    {
        return DB::transaction(function () use ($dto) {
            $storagePath = $this->uploadFile($dto);

            $study = BiosignalStudy::create([
                'patient_id' => $dto->patientId,
                'organization_id' => $dto->organizationId,
                'file_type' => $dto->fileType,
                'specialty' => $dto->specialty,
                'original_filename' => $dto->originalFilename,
                'disk' => $this->resolveDisk(),
                'storage_path' => $storagePath,
                'status' => 'pending',
                'size_bytes' => $dto->file->getSize(),
                'uploaded_by' => $dto->uploadedBy,
            ]);

            ProcessBiosignalJob::dispatch($study->id);

            Log::info('Biosignal study created', [
                'study_id' => $study->id,
                'patient_id' => $dto->patientId,
                'file_type' => $dto->fileType,
            ]);

            return $study;
        }, attempts: 3);
    }

    private function uploadFile(StoreBiosignalDTO $dto): string
    {
        $disk = $this->resolveDisk();
        $timestamp = now()->format('Ymd_His');
        $hashName = pathinfo($dto->file->hashName(), PATHINFO_FILENAME);
        $path = "patients/{$dto->patientId}/biosignals/{$timestamp}_{$hashName}.{$dto->fileType}";

        Storage::disk($disk)->put($path, file_get_contents($dto->file->getRealPath()));

        return $path;
    }

    private function resolveDisk(): string
    {
        try {
            $bucket = (string) config('filesystems.disks.gcs.bucket');
            if ($bucket !== '') {
                Storage::disk('gcs');

                return 'gcs';
            }
        } catch (\Throwable $e) {
            Log::warning('Biosignal: GCS no disponible, fallback a public', [
                'error' => $e->getMessage(),
            ]);
        }

        return 'public';
    }
}
