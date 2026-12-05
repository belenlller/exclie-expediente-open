<?php

namespace App\Domain\Clinical\Actions;

use App\Models\ClinicalResult;
use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class StoreClinicalResultAction
{
    public function execute(array $validated, int $orgId, int $userId, ?UploadedFile $file): ClinicalResult
    {
        return DB::transaction(function () use ($validated, $orgId, $userId, $file) {
            $fileId = $file ? $this->uploadFile($file, $userId) : null;

            return ClinicalResult::create([
                'organization_id' => $orgId,
                'created_by_user_id' => $userId,
                'patient_id' => $validated['patient_id'],
                'title' => $validated['title'],
                'result_text' => $validated['result_text'],
                'observed_at' => $validated['observed_at'],
                'file_id' => $fileId,
                'link' => $validated['link'] ?? null,
                'consultation_id' => $validated['consultation_id'] ?? null,
            ]);
        }, attempts: 3);
    }

    public function uploadFile(UploadedFile $file, int $userId): int
    {
        $disk = 'public';
        $extension = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $hashName = pathinfo($file->hashName(), PATHINFO_FILENAME);
        $path = $file->storeAs('clinical-results', "{$hashName}.{$extension}", $disk);

        if ($path === false || $path === '') {
            throw new \RuntimeException(
                "No se pudo guardar el archivo en storage (disk: {$disk}). Verifica permisos del directorio."
            );
        }

        $storedFile = StoredFile::create([
            'uploaded_by_user_id' => $userId,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->getSize(),
        ]);

        return $storedFile->id;
    }
}
