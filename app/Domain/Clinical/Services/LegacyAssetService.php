<?php

namespace App\Domain\Clinical\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Lee assets del sistema legacy v1 (bucket gs://bucket-de-la-instalacion/legacy-v1/).
 *
 * Estructura del bucket:
 *   imagenes/pacientes/{legacy_id}/perfil*.jpeg     ← foto de perfil
 *   archivos/{legacy_id}/{file}                      ← PDFs (labs, ECG)
 *   driveg/{filename}                                ← imágenes consultas (flat)
 *   PDF/file/informe*.pdf                            ← informes aseguradoras
 *
 * El acceso es READ-ONLY desde Laravel; los archivos se sirven via streaming
 * proxy (LegacyAssetController) con autenticación + autorización Eloquent.
 */
class LegacyAssetService
{
    private const DISK = 'legacy_v1';

    public function listPatientFiles(int $legacyId): array
    {
        return Cache::remember(
            "legacy.files.{$legacyId}",
            now()->addMinutes(15),
            fn () => $this->fetchPatientFiles($legacyId),
        );
    }

    public function profilePhotoPath(int $legacyId): ?string
    {
        return Cache::remember(
            "legacy.profile.{$legacyId}",
            now()->addMinutes(60),
            fn () => $this->findProfilePhoto($legacyId),
        );
    }

    public function get(string $path): ?string
    {
        try {
            return Storage::disk(self::DISK)->get($path);
        } catch (\Throwable $e) {
            Log::warning('Legacy asset get failed', ['path' => $path, 'error' => $e->getMessage()]);
            return null;
        }
    }

    public function exists(string $path): bool
    {
        try {
            return Storage::disk(self::DISK)->exists($path);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function mimeType(string $path): string
    {
        try {
            $mime = Storage::disk(self::DISK)->mimeType($path);
            return $mime ?: 'application/octet-stream';
        } catch (\Throwable $e) {
            return 'application/octet-stream';
        }
    }

    public function size(string $path): int
    {
        try {
            return (int) Storage::disk(self::DISK)->size($path);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    public function readStream(string $path)
    {
        try {
            return Storage::disk(self::DISK)->readStream($path);
        } catch (\Throwable $e) {
            Log::warning('Legacy asset readStream failed', ['path' => $path, 'error' => $e->getMessage()]);
            return null;
        }
    }

    private function findProfilePhoto(int $legacyId): ?string
    {
        $prefix = "imagenes/pacientes/{$legacyId}";
        try {
            $files = Storage::disk(self::DISK)->files($prefix);
            if (empty($files)) {
                return null;
            }
            // Preferir 'perfil*' o tomar el primero
            foreach ($files as $f) {
                if (stripos(basename($f), 'perfil') === 0) {
                    return $f;
                }
            }
            return $files[0] ?? null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function fetchPatientFiles(int $legacyId): array
    {
        $prefix = "archivos/{$legacyId}";
        try {
            $files = Storage::disk(self::DISK)->files($prefix);
        } catch (\Throwable $e) {
            Log::warning('Legacy listPatientFiles failed', ['legacy_id' => $legacyId, 'error' => $e->getMessage()]);
            return [];
        }

        return collect($files)
            ->map(function (string $path) {
                $name = basename($path);
                return [
                    'path' => $path,
                    'name' => $name,
                    'extension' => pathinfo($name, PATHINFO_EXTENSION),
                    'size_bytes' => $this->size($path),
                ];
            })
            ->sortByDesc('name')
            ->values()
            ->all();
    }
}
