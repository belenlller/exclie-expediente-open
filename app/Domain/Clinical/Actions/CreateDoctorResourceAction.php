<?php

namespace App\Domain\Clinical\Actions;

use App\Domain\Clinical\DTOs\DoctorResourceDTO;
use App\Models\DoctorResource;
use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

final class CreateDoctorResourceAction
{
    public function execute(DoctorResourceDTO $dto, ?UploadedFile $file = null): DoctorResource
    {
        return DB::transaction(function () use ($dto, $file) {
            $fileId = $file ? $this->storeFile($file, $dto->userId, $dto->organizationId) : null;

            return DoctorResource::create([
                ...$dto->toResourceAttributes(),
                'file_id' => $fileId,
            ]);
        }, attempts: 3);
    }

    private function storeFile(UploadedFile $file, int $userId, int $organizationId): int
    {
        $disk = $this->resolveStorageDisk(
            (string) config('filesystems.doctor_resources_disk', 'local')
        );

        $baseDir = sprintf('doctor-resources/org_%d/user_%d', $organizationId, $userId);
        $path = $file->store($baseDir, $disk);

        return StoredFile::create([
            'uploaded_by_user_id' => $userId,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size_bytes' => $file->getSize(),
        ])->id;
    }

    private function resolveStorageDisk(string $preferredDisk): string
    {
        if (! array_key_exists($preferredDisk, config('filesystems.disks', []))) {
            return 'local';
        }

        try {
            Storage::disk($preferredDisk);

            return $preferredDisk;
        } catch (InvalidArgumentException $e) {
            Log::warning('DoctorResource upload fallback a local por driver no soportado', [
                'requested_disk' => $preferredDisk,
                'error' => $e->getMessage(),
            ]);

            return 'local';
        }
    }
}
