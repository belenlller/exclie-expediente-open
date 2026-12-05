<?php

namespace App\Domain\Clinical\Actions;

use App\Jobs\ProcessRadiologyChunkUpload;
use App\Models\Patient;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class UploadDicomAction
{
    public const DICOM_MAX_UPLOAD_KB = 2097152; // 2 GB

    public const DICOM_MAX_UPLOAD_BYTES = 2147483648; // 2 GB

    public const CHUNK_SIZE_BYTES = 2097152; // 2 MB (compatible con upload_max_filesize=2M default de PHP)

    /**
     * Legacy single-file upload (compatibilidad).
     */
    public function uploadLegacy(Patient $patient, UploadedFile $file, int $userId): StoredFile
    {
        $disk = $this->resolveRadiologyDisk();
        $extension = Str::lower($file->getClientOriginalExtension() ?: 'zip');
        $hashName = pathinfo($file->hashName(), PATHINFO_FILENAME);

        $path = $file->storeAs(
            "patients/{$patient->id}/radiology/dicom",
            "{$hashName}.{$extension}",
            $disk
        );

        return DB::transaction(fn () => StoredFile::create([
            'uploaded_by_user_id' => $userId,
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType() ?: 'application/zip',
            'size_bytes' => $file->getSize(),
        ]), attempts: 3);
    }

    /**
     * Inicializa sesión de carga chunked.
     */
    public function init(Patient $patient, array $validated, int $userId): array
    {
        $uploadUuid = (string) Str::uuid();

        $upload = DB::transaction(fn () => RadiologyUpload::create([
            'organization_id' => (int) $patient->organization_id,
            'patient_id' => $patient->id,
            'consultation_id' => $validated['consultation_id'] ?? null,
            'uploaded_by_user_id' => $userId,
            'upload_uuid' => $uploadUuid,
            'status' => 'initiated',
            'original_name' => $validated['file_name'],
            'mime_type' => $validated['mime_type'] ?? 'application/zip',
            'size_bytes' => (int) $validated['size_bytes'],
            'total_chunks' => (int) $validated['total_chunks'],
            'uploaded_chunks' => 0,
        ]), attempts: 3);

        $this->ensureChunkDirectory($uploadUuid);

        return [
            'success' => true,
            'upload_uuid' => $upload->upload_uuid,
            'chunk_size' => self::CHUNK_SIZE_BYTES,
            'total_chunks' => $upload->total_chunks,
            'max_upload_bytes' => self::DICOM_MAX_UPLOAD_BYTES,
        ];
    }

    /**
     * Recibe y persiste un chunk individual.
     */
    public function receiveChunk(Patient $patient, string $uploadUuid, int $chunkIndex, UploadedFile $chunkFile): array
    {
        $upload = $this->findUploadOrFail($uploadUuid, $patient);

        abort_if($upload->status === 'completed', 409, 'La carga ya fue completada.');

        if ($chunkIndex >= $upload->total_chunks) {
            throw ValidationException::withMessages([
                'chunk_index' => 'chunk_index fuera de rango.',
            ]);
        }

        $chunksDir = $this->ensureChunkDirectory($upload->upload_uuid);
        $chunkPath = $chunksDir.DIRECTORY_SEPARATOR.$chunkIndex.'.part';
        $chunkFile->move($chunksDir, $chunkIndex.'.part');

        abort_unless(is_file($chunkPath), 500, 'No se pudo persistir el chunk.');

        $uploadedChunks = $this->countUploadedChunks($chunksDir);
        $upload->update([
            'status' => 'uploading',
            'uploaded_chunks' => $uploadedChunks,
        ]);

        return [
            'success' => true,
            'uploaded_chunks' => $uploadedChunks,
            'total_chunks' => $upload->total_chunks,
            'progress_percent' => (int) floor(($uploadedChunks / max(1, $upload->total_chunks)) * 100),
        ];
    }

    /**
     * Finaliza la carga chunked y despacha procesamiento.
     */
    public function complete(Patient $patient, string $uploadUuid): array
    {
        $upload = $this->findUploadOrFail($uploadUuid, $patient);

        $chunksDir = $this->chunkDirectory($upload->upload_uuid);
        $uploadedChunks = $this->countUploadedChunks($chunksDir);

        if ($uploadedChunks !== $upload->total_chunks) {
            throw ValidationException::withMessages([
                'upload_uuid' => 'Faltan chunks por subir.',
            ]);
        }

        $upload->update([
            'uploaded_chunks' => $uploadedChunks,
        ]);

        // Ejecutar procesamiento síncrono — queue worker puede no estar activo
        // y dispatch() al driver database no lanza excepción (inserta silenciosamente).
        // Para archivos DICOM sin Healthcare API, el procesamiento tarda < 1 min.
        $upload->update(['status' => 'processing']);

        try {
            set_time_limit(600); // 10 min para archivos grandes

            (new ProcessRadiologyChunkUpload($upload->id))->handle(
                app(\App\Domain\Clinical\Services\GoogleHealthcareService::class)
            );

            Log::info('DICOM processing completed synchronously', [
                'upload_uuid' => $upload->upload_uuid,
                'upload_id' => $upload->id,
            ]);
        } catch (\Throwable $e) {
            // El job ya maneja su propio status update en caso de fallo
            Log::error('DICOM synchronous processing failed', [
                'upload_uuid' => $upload->upload_uuid,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'success' => true,
            'message' => 'Carga recibida. Procesando estudio DICOM en segundo plano.',
            'upload_uuid' => $upload->upload_uuid,
        ];
    }

    private function findUploadOrFail(string $uploadUuid, Patient $patient): RadiologyUpload
    {
        $upload = RadiologyUpload::query()
            ->where('upload_uuid', $uploadUuid)
            ->where('patient_id', $patient->id)
            ->where('organization_id', (int) $patient->organization_id)
            ->first();

        abort_unless($upload !== null, 404, 'Sesión de carga no encontrada.');

        return $upload;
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
            Log::warning('PACS: GCS no disponible, fallback a public', [
                'error' => $e->getMessage(),
            ]);
        }

        return 'public';
    }

    private function ensureChunkDirectory(string $uploadUuid): string
    {
        $dir = $this->chunkDirectory($uploadUuid);

        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw ValidationException::withMessages([
                'upload' => 'No se pudo inicializar carpeta temporal de carga.',
            ]);
        }

        return $dir;
    }

    private function chunkDirectory(string $uploadUuid): string
    {
        return storage_path("app/private/pacs/chunks/{$uploadUuid}");
    }

    private function countUploadedChunks(string $chunksDir): int
    {
        if (! is_dir($chunksDir)) {
            return 0;
        }

        $files = glob($chunksDir.DIRECTORY_SEPARATOR.'*.part');

        return is_array($files) ? count($files) : 0;
    }
}
