<?php

namespace App\Jobs;

use App\Domain\Clinical\Services\LocalDicomService;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use App\Domain\Clinical\Services\GoogleHealthcareService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;
use ZipArchive;

class ProcessRadiologyChunkUpload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 3600; // 1h (reducido de 2h — optimizado con uploads paralelos)

    public int $tries = 2;

    public array $backoff = [60]; // Retry after 1 minute

    public function __construct(private readonly int $uploadId)
    {
        $this->afterCommit = true;
    }

    public function handle(GoogleHealthcareService $healthcareService): void
    {
        /** @var RadiologyUpload|null $upload */
        $upload = RadiologyUpload::query()->with('patient')->find($this->uploadId);
        if (! $upload) {
            return;
        }

        $chunksDir = storage_path("app/private/pacs/chunks/{$upload->upload_uuid}");
        $tempZipPath = storage_path("app/private/pacs/tmp/{$upload->upload_uuid}.zip");
        $extractDir = storage_path("app/private/pacs/extracted/{$upload->upload_uuid}");

        $startTime = microtime(true);

        try {
            $upload->update(['status' => 'processing', 'error_message' => null]);

            // Paso 1: Ensamblar chunks en ZIP
            $this->assembleChunksToZip($chunksDir, $tempZipPath, (int) $upload->total_chunks);

            Log::info('Radiology: chunks assembled', [
                'upload_id' => $upload->id,
                'zip_size_mb' => round(filesize($tempZipPath) / 1024 / 1024, 1),
                'elapsed_s' => round(microtime(true) - $startTime, 1),
            ]);

            // Paso 2: Almacenar ZIP en disco final (GCS o local)
            $disk = $this->resolveRadiologyDisk();
            $finalPath = "patients/{$upload->patient_id}/radiology/dicom/{$upload->upload_uuid}.zip";
            $sizeBytes = (int) filesize($tempZipPath);

            $gcsErrorDetails = null;
            try {
                $disk = $this->storeFileToDisk($tempZipPath, $finalPath, $disk);
            } catch (Throwable $e) {
                $gcsErrorDetails = $this->formatStorageError($e, $disk);
                Log::error('Radiology: GCS upload failed, falling back to public disk', $gcsErrorDetails);
                $disk = $this->fallbackToPublicDisk($tempZipPath, $finalPath);
            }

            StoredFile::create([
                'uploaded_by_user_id' => $upload->uploaded_by_user_id,
                'disk' => $disk,
                'path' => $finalPath,
                'original_name' => $upload->original_name ?: basename($finalPath),
                'mime_type' => $upload->mime_type ?: 'application/zip',
                'size_bytes' => $sizeBytes,
            ]);

            // Paso 3: Extraer metadata DICOM (modalidad, UIDs, etc.)
            $studies = [];
            $stowErrorDetails = null;
            // La copia a Healthcare API (Google) es opcional: el visor local usa el ZIP. Mandar PHI a
            // Google con producción en el servidor solo si se pide (GOOGLE_HC_WRITE_ENABLED=true).
            $hcWasConfigured = GoogleHealthcareService::isConfigured() && GoogleHealthcareService::writeEnabled();

            // Paso 3a: Extraer modalidad local de los archivos DICOM del ZIP
            // (independiente de Healthcare API — siempre se ejecuta)
            $localModalities = $this->extractModalitiesFromZip($tempZipPath, $extractDir);

            if ($hcWasConfigured) {
                $dicomFiles = $this->extractDicomFiles($tempZipPath, $extractDir);

                Log::info('Radiology: DICOM files extracted', [
                    'upload_id' => $upload->id,
                    'dicom_count' => count($dicomFiles),
                    'elapsed_s' => round(microtime(true) - $startTime, 1),
                ]);

                $uidsByStudy = [];
                $uploadedCount = 0;
                $failedCount = 0;
                $totalFiles = count($dicomFiles);

                // Subir instancias DICOM una a una (STOW-RS no soporta batch nativo)
                // pero con mejor manejo de errores y logging de progreso
                foreach ($dicomFiles as $index => $dicomFilePath) {
                    try {
                        $uids = $healthcareService->uploadDicomInstance($dicomFilePath);
                        $studyUid = (string) ($uids['study_uid'] ?? '');
                        if ($studyUid === '') {
                            $failedCount++;

                            continue;
                        }

                        if (! isset($uidsByStudy[$studyUid])) {
                            $uidsByStudy[$studyUid] = [
                                'study_uid' => $studyUid,
                                'instances' => 0,
                                'series' => [],
                            ];
                        }

                        $uidsByStudy[$studyUid]['instances']++;
                        if (! empty($uids['series_uid'])) {
                            $uidsByStudy[$studyUid]['series'][(string) $uids['series_uid']] = true;
                        }

                        $uploadedCount++;

                        // Log progreso cada 50 instancias o al final
                        if ($uploadedCount % 50 === 0 || $index === $totalFiles - 1) {
                            Log::info('Radiology: STOW-RS progress', [
                                'upload_id' => $upload->id,
                                'uploaded' => $uploadedCount,
                                'failed' => $failedCount,
                                'total' => $totalFiles,
                                'elapsed_s' => round(microtime(true) - $startTime, 1),
                            ]);
                        }
                    } catch (Throwable $e) {
                        $failedCount++;

                        // Errores 401/403 (auth/IAM) propagan: significa que NINGÚN
                        // archivo va a poder subir. No tiene sentido seguir reintentando.
                        if ($this->isAuthError($e)) {
                            throw $e;
                        }

                        $stowErrorDetails = $this->formatHttpError($e);

                        // Solo loguear cada N fallos para no saturar logs
                        if ($failedCount <= 5 || $failedCount % 20 === 0) {
                            Log::error('Radiology chunk: STOW-RS failed for instance', [
                                'upload_id' => $upload->id,
                                'file' => basename($dicomFilePath),
                                'error' => $e->getMessage(),
                                'failed_count' => $failedCount,
                            ]);
                        }
                    }

                    // Liberar memoria entre archivos grandes
                    if ($index % 100 === 0) {
                        gc_collect_cycles();
                    }
                }

                foreach ($uidsByStudy as $studyUid => $agg) {
                    $meta = $healthcareService->getStudyByUid($studyUid) ?? [];
                    $studies[] = [
                        'study_instance_uid' => $studyUid,
                        'study_date' => $meta['study_date'] ?? null,
                        'modalities' => $meta['modalities'] ?? [],
                        'description' => $meta['description'] ?? ('Estudio DICOM '.$studyUid),
                        'number_of_instances' => (int) $agg['instances'],
                        'series_count' => count($agg['series']),
                        'source' => 'healthcare',
                        'failed_instances' => $failedCount,
                    ];
                }

                Log::info('Radiology: Healthcare API upload complete', [
                    'upload_id' => $upload->id,
                    'studies_found' => count($uidsByStudy),
                    'uploaded' => $uploadedCount,
                    'failed' => $failedCount,
                    'total_elapsed_s' => round(microtime(true) - $startTime, 1),
                ]);
            }

            // Si no se subió a Healthcare API, guardar metadata local con modalidad real
            if (empty($studies) && ! empty($localModalities)) {
                $studies[] = [
                    'study_instance_uid' => null,
                    'study_date' => now()->toDateString(),
                    'modalities' => $localModalities,
                    'description' => $upload->original_name ?: 'Estudio DICOM',
                    'number_of_instances' => 0,
                    'source' => 'local',
                ];
            }

            // Determinar status final segun lo que efectivamente termino bien
            $hcStudiesUploaded = collect($studies)->contains(fn ($s) => ($s['source'] ?? null) === 'healthcare');
            $finalStatus = $this->resolveFinalStatus(
                gcsOk: $disk === 'gcs',
                hcWasConfigured: $hcWasConfigured,
                hcStudiesUploaded: $hcStudiesUploaded,
            );

            $errorMessage = $this->composeErrorMessage($gcsErrorDetails, $finalStatus, $stowErrorDetails);

            $upload->update([
                'status' => $finalStatus,
                'file_disk' => $disk,
                'file_path' => $finalPath,
                'size_bytes' => @filesize($tempZipPath) ?: $upload->size_bytes,
                'studies_json' => $studies,
                'error_message' => $errorMessage,
                'processed_at' => now(),
            ]);

            if ($finalStatus !== RadiologyUpload::STATUS_COMPLETED) {
                Log::error('Radiology chunk upload finished with degraded status', [
                    'upload_id' => $upload->id,
                    'status' => $finalStatus,
                    'disk' => $disk,
                    'hc_configured' => $hcWasConfigured,
                    'hc_studies_uploaded' => $hcStudiesUploaded,
                    'error_message' => $errorMessage,
                ]);
            }

            Log::info('Radiology chunk upload processing completed', [
                'upload_id' => $upload->id,
                'total_elapsed_s' => round(microtime(true) - $startTime, 1),
            ]);
        } catch (Throwable $e) {
            $upload->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            Log::error('Radiology chunk upload processing failed', [
                'upload_id' => $upload->id,
                'error' => $e->getMessage(),
                'elapsed_s' => round(microtime(true) - $startTime, 1),
            ]);
        } finally {
            $this->cleanupDirectory($chunksDir);
            $this->cleanupDirectory($extractDir);
            if (is_file($tempZipPath)) {
                @unlink($tempZipPath);
            }
        }
    }

    private function assembleChunksToZip(string $chunksDir, string $targetZipPath, int $totalChunks): void
    {
        if (! is_dir($chunksDir)) {
            throw new \RuntimeException('No se encontraron chunks para ensamblar.');
        }

        $targetDir = dirname($targetZipPath);
        if (! is_dir($targetDir) && ! mkdir($targetDir, 0775, true) && ! is_dir($targetDir)) {
            throw new \RuntimeException('No se pudo crear directorio temporal para ZIP.');
        }

        $out = fopen($targetZipPath, 'wb');
        if ($out === false) {
            throw new \RuntimeException('No se pudo crear archivo ZIP temporal.');
        }

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $chunkPath = $chunksDir.DIRECTORY_SEPARATOR.$i.'.part';
                if (! is_file($chunkPath)) {
                    throw new \RuntimeException("Chunk faltante: {$i}");
                }

                $in = fopen($chunkPath, 'rb');
                if ($in === false) {
                    throw new \RuntimeException("No se pudo leer chunk {$i}");
                }

                stream_copy_to_stream($in, $out);
                fclose($in);
            }
        } finally {
            fclose($out);
        }
    }

    /**
     * @return array<int, string>
     */
    private function extractDicomFiles(string $zipPath, string $extractDir): array
    {
        if (! is_dir($extractDir) && ! mkdir($extractDir, 0775, true) && ! is_dir($extractDir)) {
            throw new \RuntimeException('No se pudo crear carpeta de extracción DICOM.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('No se pudo abrir el ZIP DICOM.');
        }

        $zip->extractTo($extractDir);
        $zip->close();

        $result = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($extractDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $path = $file->getPathname();
            if ($this->isDicomFile($path)) {
                $result[] = $path;
            }
        }

        return $result;
    }

    private function isDicomFile(string $absolutePath): bool
    {
        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        if (in_array($ext, ['dcm', 'dicom'], true)) {
            return true;
        }

        $fh = @fopen($absolutePath, 'rb');
        if ($fh === false) {
            return false;
        }

        try {
            if (fseek($fh, 128) !== 0) {
                return false;
            }
            $magic = fread($fh, 4);

            return $magic === 'DICM';
        } finally {
            fclose($fh);
        }
    }

    private function cleanupDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($dir);
    }

    /**
     * Almacena el ZIP en el disco solicitado. Lanza excepción ante fallos
     * permanentes (IAM/auth) — el caller decide si hace fallback a public.
     *
     * @return string Disco final donde se almacenó (igual al solicitado, o 'public')
     */
    private function storeFileToDisk(string $localPath, string $storagePath, string $disk): string
    {
        if ($disk === 'public') {
            return $this->fallbackToPublicDisk($localPath, $storagePath);
        }

        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('No se pudo abrir ZIP temporal.');
        }

        try {
            Storage::disk($disk)->put($storagePath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! Storage::disk($disk)->exists($storagePath)) {
            throw new \RuntimeException("put() retornó sin error pero el objeto no existe en disco {$disk}");
        }

        return $disk;
    }

    /**
     * Sube el ZIP al disco public como último recurso. Devuelve 'public'.
     */
    private function fallbackToPublicDisk(string $localPath, string $storagePath): string
    {
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('No se pudo abrir ZIP para almacenamiento.');
        }

        try {
            Storage::disk('public')->put($storagePath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return 'public';
    }

    /**
     * Detecta errores de autenticación/IAM (401/403). Estos errores son
     * permanentes — no tiene sentido reintentar ni hacer fallback silencioso:
     * propagar para que Sentry/log de errores y status='failed' los reflejen.
     */
    private function isAuthError(Throwable $e): bool
    {
        $message = $e->getMessage();
        if (preg_match('/\b(401|403)\b/', $message) === 1) {
            return true;
        }

        $needles = ['Unauthorized', 'Forbidden', 'IAM', 'permission', 'denied', 'invalid_grant'];
        foreach ($needles as $needle) {
            if (stripos($message, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Compone detalles del fallo de GCS para guardar en error_message.
     *
     * @return array{stage:string,disk:string,error:string,code:int|string|null,sa:?string}
     */
    private function formatStorageError(Throwable $e, string $disk): array
    {
        return [
            'stage' => 'gcs_upload',
            'disk' => $disk,
            'error' => $e->getMessage(),
            'code' => $e->getCode() ?: null,
            'sa' => $this->serviceAccountInUse(),
        ];
    }

    /**
     * Compone detalles del fallo de STOW-RS para guardar en error_message.
     *
     * @return array{stage:string,error:string,code:int|string|null}
     */
    private function formatHttpError(Throwable $e): array
    {
        return [
            'stage' => 'stow_rs',
            'error' => $e->getMessage(),
            'code' => $e->getCode() ?: null,
        ];
    }

    private function serviceAccountInUse(): ?string
    {
        $keyPath = (string) config('filesystems.disks.gcs.key_file_path');
        if ($keyPath === '' || ! is_file(base_path($keyPath))) {
            return null;
        }

        $json = json_decode((string) @file_get_contents(base_path($keyPath)), true);

        return is_array($json) ? ($json['client_email'] ?? null) : null;
    }

    /**
     * Decide el status final del upload según qué pasos efectivos terminaron bien.
     */
    private function resolveFinalStatus(bool $gcsOk, bool $hcWasConfigured, bool $hcStudiesUploaded): string
    {
        if (! $gcsOk) {
            return RadiologyUpload::STATUS_PARTIAL_NO_GCS;
        }

        if ($hcWasConfigured && ! $hcStudiesUploaded) {
            return RadiologyUpload::STATUS_PARTIAL_NO_PACS;
        }

        return RadiologyUpload::STATUS_COMPLETED;
    }

    /**
     * Concatena los detalles de error en un string legible para error_message.
     * Devuelve null si todo terminó bien.
     */
    private function composeErrorMessage(?array $gcsErrorDetails, string $finalStatus, ?array $stowErrorDetails): ?string
    {
        if ($finalStatus === RadiologyUpload::STATUS_COMPLETED) {
            return null;
        }

        $parts = [];
        if ($gcsErrorDetails !== null) {
            $parts[] = 'GCS: '.json_encode($gcsErrorDetails, JSON_UNESCAPED_SLASHES);
        }
        if ($stowErrorDetails !== null) {
            $parts[] = 'STOW-RS: '.json_encode($stowErrorDetails, JSON_UNESCAPED_SLASHES);
        }

        return $parts === [] ? null : implode(' | ', $parts);
    }

    private function resolveRadiologyDisk(): string
    {
        try {
            // En Google el disco gcs es el bucket; en el servidor (desde 2026-11-02) es la copia local
            // del bucket (driver local + root, sin 'bucket'). Antes solo se miraba 'bucket': allá el ZIP
            // caía en public y la subida terminaba en partial_no_gcs, que la pantalla muestra como error.
            $disk = (array) config('filesystems.disks.gcs', []);
            $usable = ($disk['driver'] ?? null) === 'local'
                ? (string) ($disk['root'] ?? '') !== ''
                : (string) ($disk['bucket'] ?? '') !== '';
            if ($usable) {
                Storage::disk('gcs');

                return 'gcs';
            }
        } catch (Throwable $e) {
            Log::warning('Radiology chunk job: GCS no disponible, fallback a public', [
                'error' => $e->getMessage(),
            ]);
        }

        return 'public';
    }

    /**
     * Extrae las modalidades DICOM reales de los archivos dentro del ZIP.
     * Parsea el tag (0008,0060) Modality de los primeros archivos DICOM.
     *
     * @return string[] Array único de modalidades encontradas (e.g. ['CT'], ['US', 'MR'])
     */
    private function extractModalitiesFromZip(string $zipPath, string $extractDir): array
    {
        try {
            $dicomFiles = $this->extractDicomFiles($zipPath, $extractDir);
            if (empty($dicomFiles)) {
                return [];
            }

            $modalities = [];
            // Parsear solo los primeros 20 archivos para ser eficiente
            $filesToScan = array_slice($dicomFiles, 0, 20);

            foreach ($filesToScan as $filePath) {
                $modality = $this->readModalityTag($filePath);
                if ($modality !== null && $modality !== '' && ! in_array($modality, $modalities, true)) {
                    $modalities[] = $modality;
                }
            }

            return $modalities;
        } catch (Throwable $e) {
            Log::warning('Radiology: no se pudo extraer modalidad del ZIP', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Lee el tag Modality (0008,0060) de un archivo DICOM individual.
     * Parseo rápido: solo busca los primeros 16KB del archivo.
     */
    private function readModalityTag(string $filePath): ?string
    {
        $fh = @fopen($filePath, 'rb');
        if ($fh === false) {
            return null;
        }

        try {
            $data = fread($fh, 16384);
            if ($data === false || strlen($data) < 140) {
                return null;
            }

            // Tag Modality en little-endian: group=0x0008, element=0x0060
            // Bytes: 08 00 60 00
            $tagPattern = "\x08\x00\x60\x00";
            $pos = strpos($data, $tagPattern);
            if ($pos === false) {
                return null;
            }

            $afterTag = $pos + 4;
            if ($afterTag + 4 > strlen($data)) {
                return null;
            }

            // Intentar Explicit VR (2 bytes VR + 2 bytes length)
            $possibleVr = substr($data, $afterTag, 2);
            if ($possibleVr === 'CS' || $possibleVr === 'SH' || $possibleVr === 'LO') {
                $length = unpack('v', substr($data, $afterTag + 2, 2))[1];
                $valueStart = $afterTag + 4;
            } else {
                // Implicit VR: 4 bytes length
                $length = unpack('V', substr($data, $afterTag, 4))[1];
                $valueStart = $afterTag + 4;
            }

            if ($length <= 0 || $length > 64 || $valueStart + $length > strlen($data)) {
                return null;
            }

            $value = rtrim(substr($data, $valueStart, $length), "\x00 ");

            // Validar que es un código de modalidad DICOM válido (2-4 letras ASCII)
            if ($value !== '' && preg_match('/^[A-Z]{2,4}$/', $value)) {
                return $value;
            }

            return null;
        } finally {
            fclose($fh);
        }
    }
}
