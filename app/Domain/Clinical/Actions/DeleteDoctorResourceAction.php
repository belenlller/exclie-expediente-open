<?php

namespace App\Domain\Clinical\Actions;

use App\Models\DoctorResource;
use App\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

final class DeleteDoctorResourceAction
{
    public function execute(DoctorResource $resource): void
    {
        DB::transaction(function () use ($resource) {
            if ($resource->file_id) {
                $this->deleteFile($resource->file_id);
            }

            $resource->delete();
        }, attempts: 3);
    }

    private function deleteFile(int $fileId): void
    {
        $file = StoredFile::find($fileId);
        if (! $file) {
            return;
        }

        try {
            Storage::disk($file->disk)->delete($file->path);
        } catch (InvalidArgumentException $e) {
            Log::warning('DoctorResource delete fallback: disk no soportado, se elimina solo registro', [
                'file_id' => $file->id,
                'disk' => $file->disk,
                'error' => $e->getMessage(),
            ]);
        }

        $file->delete();
    }
}
