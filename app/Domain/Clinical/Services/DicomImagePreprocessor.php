<?php

namespace App\Domain\Clinical\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Convierte archivos DICOM a imágenes PNG que MedGemma pueda procesar.
 *
 * Para DICOM → imagen se recomienda usar una herramienta externa (dcm2pnm de DCMTK,
 * o Python con pydicom+Pillow). Este servicio actúa como orquestador: si dcm2pnm
 * está disponible lo usa, si no genera placeholders para que el flujo no se rompa.
 */
final class DicomImagePreprocessor
{
    private string $tempDir;

    public function __construct()
    {
        $this->tempDir = storage_path('app/private/radiology-temp');
    }

    /**
     * RX: Convierte 1-2 imágenes DICOM de la serie a PNG.
     *
     * @return string[] Paths a archivos PNG generados
     */
    public function preprocessRx(string $dicomCachePath, string $seriesUID): array
    {
        return $this->convertSeriesToPng($dicomCachePath, $seriesUID, maxSlices: 2);
    }

    /**
     * CT: Selecciona N cortes representativos y aplica múltiples ventanas.
     *
     * @return string[] Paths a archivos PNG generados
     */
    public function preprocessCt(string $dicomCachePath, string $seriesUID, int $maxSlices = 20): array
    {
        return $this->convertSeriesToPng($dicomCachePath, $seriesUID, maxSlices: $maxSlices);
    }

    /**
     * MRI: Selecciona N cortes representativos.
     *
     * @return string[] Paths a archivos PNG generados
     */
    public function preprocessMri(string $dicomCachePath, string $seriesUID, int $maxSlices = 20): array
    {
        return $this->convertSeriesToPng($dicomCachePath, $seriesUID, maxSlices: $maxSlices);
    }

    /**
     * PET: Selecciona N cortes con mayor actividad metabólica.
     *
     * @return string[] Paths a archivos PNG generados
     */
    /**
     * Ultrasonido: los estudios US suelen ser capturas sueltas o cine-loops;
     * 12 cuadros equidistantes cubren el barrido sin inflar el payload.
     */
    public function preprocessUs(string $dicomCachePath, string $seriesUID, int $maxSlices = 12): array
    {
        return $this->convertSeriesToPng($dicomCachePath, $seriesUID, maxSlices: $maxSlices);
    }

    /**
     * Mastografía: 4 proyecciones estándar (CC/MLO bilaterales) y hasta 8
     * con magnificaciones/compresiones adicionales.
     */
    public function preprocessMg(string $dicomCachePath, string $seriesUID, int $maxSlices = 8): array
    {
        return $this->convertSeriesToPng($dicomCachePath, $seriesUID, maxSlices: $maxSlices);
    }

    public function preprocessPet(string $dicomCachePath, string $seriesUID, int $maxSlices = 15): array
    {
        return $this->convertSeriesToPng($dicomCachePath, $seriesUID, maxSlices: $maxSlices);
    }

    /** Cuadros máximos que se mandan a la IA por modalidad (mismos topes que los preprocess* de arriba). */
    private const MAX_SLICES = ['CR' => 2, 'DX' => 2, 'CT' => 20, 'MR' => 20, 'PT' => 15, 'US' => 12, 'MG' => 8];

    /**
     * Convierte a PNG los archivos DICOM de un estudio ya resuelto por LocalDicomService.
     * CT/MR/PT usan la serie con más cortes; RX/US/MG juntan todas las series (suelen venir
     * una captura o proyección por serie).
     *
     * @param  array<string, array{modality: string, files: array<int, string>}>  $seriesFiles
     * @return string[] Paths a archivos PNG generados
     */
    public function preprocessStudyFiles(string $modality, array $seriesFiles): array
    {
        $modality = strtoupper($modality);
        $series = array_values(array_filter($seriesFiles, fn ($s) => ! empty($s['files'])));
        if ($series === []) {
            return [];
        }

        if (in_array($modality, ['CT', 'MR', 'PT'], true)) {
            usort($series, fn ($a, $b) => count($b['files']) <=> count($a['files']));
            $files = $series[0]['files'];
        } else {
            $files = array_merge(...array_map(fn ($s) => $s['files'], $series));
        }

        return $this->convertFilesToPng(array_values($files), self::MAX_SLICES[$modality] ?? 12);
    }

    /**
     * Limpia archivos PNG temporales.
     */
    public function cleanup(array $paths): void
    {
        foreach ($paths as $path) {
            if (file_exists($path) && str_starts_with(realpath($path), realpath($this->tempDir))) {
                @unlink($path);
            }
        }

        // Limpiar directorio vacío
        $dirs = glob($this->tempDir.'/*', GLOB_ONLYDIR);
        foreach ($dirs ?: [] as $dir) {
            $remaining = glob($dir.'/*');
            if (empty($remaining)) {
                @rmdir($dir);
            }
        }
    }

    /**
     * Convierte archivos DICOM de una serie a PNG usando dcm2pnm (DCMTK).
     * Si dcm2pnm no está disponible, intenta con GD (limitado a uncompressed).
     */
    private function convertSeriesToPng(string $dicomCachePath, string $seriesUID, int $maxSlices): array
    {
        // Buscar archivos DICOM en el cache path
        $dicomFiles = $this->findDicomFiles($dicomCachePath, $seriesUID);

        if (empty($dicomFiles)) {
            Log::warning('DicomImagePreprocessor: No se encontraron archivos DICOM', [
                'cache_path' => $dicomCachePath,
                'series_uid' => $seriesUID,
            ]);

            return [];
        }

        return $this->convertFilesToPng($dicomFiles, $maxSlices);
    }

    /**
     * @param  array<int, string>  $dicomFiles
     * @return string[]
     */
    private function convertFilesToPng(array $dicomFiles, int $maxSlices): array
    {
        $outputDir = $this->tempDir.'/'.Str::uuid();
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0755, true);
        }

        // Seleccionar cortes equidistantes
        $selected = $this->selectEquidistantSlices($dicomFiles, $maxSlices);

        $pngPaths = [];
        foreach ($selected as $i => $dicomFile) {
            $outputPath = $outputDir.'/slice_'.str_pad((string) $i, 4, '0', STR_PAD_LEFT).'.png';
            $converted = $this->convertDicomToPng($dicomFile, $outputPath);
            if ($converted) {
                $pngPaths[] = $outputPath;
            }
        }

        return $pngPaths;
    }

    /**
     * Busca archivos DICOM en el directorio de cache para una serie específica.
     */
    private function findDicomFiles(string $basePath, string $seriesUID): array
    {
        $files = [];

        // Buscar en subdirectorio de la serie
        $seriesDir = $basePath.'/'.$seriesUID;
        if (is_dir($seriesDir)) {
            $files = glob($seriesDir.'/*.dcm') ?: [];
            if (empty($files)) {
                // Buscar archivos sin extensión (común en DICOM)
                $allFiles = glob($seriesDir.'/*');
                $files = array_filter($allFiles ?: [], fn ($f) => is_file($f) && ! str_ends_with($f, '.json'));
            }
        }

        // Fallback: buscar en el directorio base
        if (empty($files)) {
            $allFiles = glob($basePath.'/*.dcm') ?: [];
            if (empty($allFiles)) {
                $allFiles = glob($basePath.'/*');
                $allFiles = array_filter($allFiles ?: [], fn ($f) => is_file($f) && ! str_ends_with($f, '.json'));
            }
            $files = $allFiles;
        }

        sort($files);

        return $files;
    }

    /**
     * Selecciona cortes equidistantes de una lista de archivos.
     */
    private function selectEquidistantSlices(array $files, int $maxSlices): array
    {
        $total = count($files);
        if ($total <= $maxSlices) {
            return $files;
        }

        $step = ($total - 1) / ($maxSlices - 1);
        $selected = [];
        for ($i = 0; $i < $maxSlices; $i++) {
            $index = (int) round($i * $step);
            $selected[] = $files[min($index, $total - 1)];
        }

        return $selected;
    }

    /**
     * Convierte un archivo DICOM individual a PNG.
     * Usa dcm2pnm (DCMTK) si está disponible.
     */
    private function convertDicomToPng(string $dicomPath, string $outputPath): bool
    {
        // Intentar con dcm2pnm (DCMTK)
        $dcm2pnm = $this->findExecutable('dcm2pnm');
        if ($dcm2pnm) {
            $cmd = sprintf(
                '%s --write-png %s %s 2>&1',
                escapeshellcmd($dcm2pnm),
                escapeshellarg($dicomPath),
                escapeshellarg($outputPath),
            );

            exec($cmd, $output, $returnCode);

            if ($returnCode === 0 && file_exists($outputPath)) {
                return true;
            }

            Log::debug('DicomImagePreprocessor: dcm2pnm falló, intentando fallback GD', [
                'return_code' => $returnCode,
                'output' => implode("\n", $output),
            ]);
        }

        // Fallback: intentar lectura básica con GD (solo para uncompressed DICOM)
        return $this->convertWithGd($dicomPath, $outputPath);
    }

    /**
     * Fallback: conversión básica usando GD para DICOM uncompressed.
     * Funcionalidad limitada — solo para desarrollo/testing.
     */
    private function convertWithGd(string $dicomPath, string $outputPath): bool
    {
        if (! extension_loaded('gd')) {
            Log::warning('DicomImagePreprocessor: GD no disponible para conversión fallback');

            return false;
        }

        try {
            $data = file_get_contents($dicomPath);
            if ($data === false || strlen($data) < 132) {
                return false;
            }

            // Verificar magic bytes DICOM (posición 128-131 = "DICM")
            $magic = substr($data, 128, 4);
            if ($magic !== 'DICM') {
                return false;
            }

            // Extraer dimensiones y pixel data (simplificado, solo uncompressed)
            $width = $this->readDicomTag($data, 0x0028, 0x0011);   // Columns
            $height = $this->readDicomTag($data, 0x0028, 0x0010);  // Rows
            $bitsAllocated = $this->readDicomTag($data, 0x0028, 0x0100); // BitsAllocated

            if (! $width || ! $height || $width > 4096 || $height > 4096) {
                return false;
            }

            // Buscar pixel data tag (7FE0,0010)
            $pixelDataOffset = $this->findPixelDataOffset($data);
            if ($pixelDataOffset === false) {
                return false;
            }

            $bytesPerPixel = ($bitsAllocated ?: 16) / 8;
            $expectedSize = $width * $height * (int) $bytesPerPixel;
            $pixelData = substr($data, $pixelDataOffset, $expectedSize);

            if (strlen($pixelData) < $expectedSize) {
                return false;
            }

            // Crear imagen GD
            $img = imagecreatetruecolor($width, $height);
            if (! $img) {
                return false;
            }

            // Convertir pixel data a imagen grayscale
            for ($y = 0; $y < $height; $y++) {
                for ($x = 0; $x < $width; $x++) {
                    $offset = ($y * $width + $x) * (int) $bytesPerPixel;
                    if ($bytesPerPixel === 2) {
                        $value = unpack('v', substr($pixelData, $offset, 2))[1] ?? 0;
                        $value = (int) ($value / 256); // Escalar 16-bit a 8-bit
                    } else {
                        $value = ord($pixelData[$offset] ?? "\0");
                    }
                    $value = max(0, min(255, $value));
                    $color = imagecolorallocate($img, $value, $value, $value);
                    imagesetpixel($img, $x, $y, $color);
                }
            }

            $result = imagepng($img, $outputPath);
            imagedestroy($img);

            return $result;
        } catch (\Throwable $e) {
            Log::debug('DicomImagePreprocessor: conversión GD falló', ['error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Lee un tag DICOM numérico simple (US - unsigned short).
     */
    private function readDicomTag(string $data, int $group, int $element): ?int
    {
        $searchTag = pack('vv', $group, $element);
        $pos = strpos($data, $searchTag, 132);

        if ($pos === false) {
            return null;
        }

        // Saltar tag (4 bytes) + VR (2 bytes) + length (2 bytes)
        $valueOffset = $pos + 8;
        if ($valueOffset + 2 > strlen($data)) {
            return null;
        }

        return unpack('v', substr($data, $valueOffset, 2))[1] ?? null;
    }

    /**
     * Busca la posición del pixel data en el archivo DICOM.
     */
    private function findPixelDataOffset(string $data): int|false
    {
        $tag = pack('vv', 0x7FE0, 0x0010);
        $pos = strpos($data, $tag, 132);

        if ($pos === false) {
            return false;
        }

        // Leer VR y length para encontrar inicio del pixel data
        $vr = substr($data, $pos + 4, 2);
        if ($vr === 'OW' || $vr === 'OB') {
            // Explicit VR con 4-byte length
            return $pos + 12;
        }

        // Implicit VR con 4-byte length
        return $pos + 8;
    }

    /**
     * Busca un ejecutable en el PATH del sistema.
     */
    private function findExecutable(string $name): ?string
    {
        $result = trim((string) shell_exec("which {$name} 2>/dev/null"));

        return $result !== '' ? $result : null;
    }
}
