<?php

namespace App\Domain\Clinical\Actions;

use App\Models\ClinicalResult;
use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class UpdateClinicalResultAction
{
    public function __construct(
        private StoreClinicalResultAction $storeAction,
    ) {}

    public function execute(ClinicalResult $result, array $validated, int $userId, ?UploadedFile $file): ClinicalResult
    {
        return DB::transaction(function () use ($result, $validated, $userId, $file) {
            $fileId = $result->file_id;

            if ($file) {
                $this->deleteOldFile($result);
                $fileId = $this->storeAction->uploadFile($file, $userId);
            }

            // Al pasar el resultado a otro paciente, la consulta ligada es del paciente anterior: la liga se quita
            // (revisión del 2026-11-29). Este formulario no elige consulta; si sigue el mismo paciente, se conserva.
            $mismoPaciente = (int) $validated['patient_id'] === (int) $result->patient_id;

            $result->update([
                'patient_id' => $validated['patient_id'],
                'consultation_id' => $mismoPaciente ? $result->consultation_id : null,
                'title' => $validated['title'],
                'result_text' => $validated['result_text'],
                'observed_at' => $validated['observed_at'],
                'file_id' => $fileId,
                'link' => $validated['link'] ?? $result->link,
            ]);

            return $result;
        }, attempts: 3);
    }

    private function deleteOldFile(ClinicalResult $result): void
    {
        if (! $result->file_id) {
            return;
        }

        $oldFile = StoredFile::find($result->file_id);

        if ($oldFile) {
            Storage::disk($oldFile->disk)->delete($oldFile->path);
            $oldFile->delete();
        }
    }
}
