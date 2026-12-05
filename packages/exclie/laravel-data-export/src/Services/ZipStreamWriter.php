<?php

declare(strict_types=1);

namespace Exclie\DataExport\Services;

use Exclie\DataExport\Models\DataExport;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipStream\CompressionMethod;
use ZipStream\ZipStream;

/**
 * Envuelve las partes en un único ZIP, escribiendo en streaming — el ZIP nunca existe
 * completo en memoria, y en disco solo existe el archivo final (nunca dos copias).
 *
 * Sobre maennchen/zipstream-php (MIT, ya instalado como dependencia transitiva 3.2.2).
 * ZIP64 queda habilitado: un respaldo de imagenología pasa de 4 GB sin esfuerzo y sin
 * ZIP64 el archivo saldría corrupto justo en los casos grandes.
 *
 * El ZIP NO va cifrado (decisión 2026-08-19): debe abrirse con doble clic en Windows 10+
 * y macOS sin instalar nada. La protección vive en la entrega (ruta autenticada, token de
 * un solo uso, caducidad, borrado tras la descarga).
 *
 * v1 soporta discos con driver `local`. Para GCS hay que verificar el stream wrapper de
 * google/cloud-storage antes de confiarle PHI — hasta entonces, error claro y temprano.
 */
class ZipStreamWriter
{
    /**
     * @param  iterable<int, array{name:string, path?:string, stream?:resource, data?:string}>  $entries
     * @return array{path:string, bytes:int}  ruta relativa dentro del disco + bytes escritos
     */
    public function write(DataExport $export, string $filename, iterable $entries): array
    {
        $diskName = (string) config('data-export.disk');
        $disk = Storage::disk($diskName);

        if (config("filesystems.disks.{$diskName}.driver") !== 'local') {
            throw new RuntimeException(
                "data-export v1 solo escribe a discos driver=local; '{$diskName}' no lo es. "
                .'Para GCS: verificar el stream wrapper de google/cloud-storage primero.'
            );
        }

        $relativePath = trim((string) config('data-export.path'), '/')."/{$export->uuid}/{$filename}";
        $absolutePath = $disk->path($relativePath);

        $dir = dirname($absolutePath);
        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio del ZIP: {$dir}");
        }

        $out = fopen($absolutePath, 'wb');
        if ($out === false) {
            throw new RuntimeException("No se pudo abrir el ZIP para escritura: {$absolutePath}");
        }

        try {
            $zip = new ZipStream(
                outputStream: $out,
                sendHttpHeaders: false,          // esto va al disco, no al navegador
                defaultEnableZeroHeader: true,   // el tamaño no se conoce de antemano
                defaultCompressionMethod: CompressionMethod::DEFLATE,
            );

            foreach ($entries as $entry) {
                if (isset($entry['path'])) {
                    $zip->addFileFromPath(fileName: $entry['name'], path: $entry['path']);
                } elseif (isset($entry['stream'])) {
                    $zip->addFileFromStream(fileName: $entry['name'], stream: $entry['stream']);
                    if (is_resource($entry['stream'])) {
                        fclose($entry['stream']);
                    }
                } elseif (isset($entry['data'])) {
                    $zip->addFile(fileName: $entry['name'], data: $entry['data']);
                }
            }

            $bytes = $zip->finish();
        } finally {
            fclose($out);
        }

        return ['path' => $relativePath, 'bytes' => $bytes];
    }
}
