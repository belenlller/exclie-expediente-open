<?php

declare(strict_types=1);

namespace Exclie\DataExport\Jobs;

use Exclie\DataExport\Contracts\ExportProfile;
use Exclie\DataExport\Enums\ExportStatus;
use Exclie\DataExport\Models\DataExport;
use Exclie\DataExport\Services\PackageDocs;
use Exclie\DataExport\Services\PartWriter;
use Exclie\DataExport\Services\ZipStreamWriter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Paso 3 de 3: ensambla el ZIP, emite manifiesto/LÉEME/visor y publica el enlace.
 *
 * DISEÑO: trocear el trabajo y escribir el ZIP en streaming están en tensión — un stream de
 * ZipStream no sobrevive entre procesos, y cada chunk corre en un job distinto. Resolución:
 * los ExportSectionJob escriben PARTES sueltas (datos/{key}.jsonl en tmp local); este job
 * las envuelve en un único ZIP en streaming, junto con los adjuntos leídos directo de su
 * disco de origen (nunca copiados a tmp). Lo caro (queries, transformaciones, checksums)
 * queda troceado; aquí solo hay I/O secuencial. Aun así este job puede ser largo con
 * volúmenes grandes: por eso corre en la cola dedicada con timeout amplio.
 */
class FinalizeExport implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 900;

    public function __construct(public DataExport $export)
    {
        $this->onQueue(config('data-export.queue'));
        $this->onConnection(config('data-export.connection'));
    }

    public function handle(
        ExportProfile $profile,
        PartWriter $parts,
        ZipStreamWriter $zip,
        PackageDocs $docs,
    ): void {
        $owner = $this->export->owner;
        $ownerLabel = $profile->ownerLabel($owner);
        $tmpDir = $parts->tmpDir($this->export);

        // 1. Recoger los meta de las secciones ya escritas (materia prima del manifiesto).
        $sections = [];
        foreach (glob("{$tmpDir}/datos/*.meta.json") ?: [] as $metaFile) {
            $sections[] = json_decode((string) file_get_contents($metaFile), true);
        }
        usort($sections, fn ($a, $b) => strcmp($a['key'], $b['key']));

        // 2. Contar adjuntos primero (van en manifiesto y LÉEME) sin materializar nada.
        $fileSources = $profile->fileSources($owner);
        $filesCount = 0;
        foreach ($fileSources as $source) {
            foreach (($source->paths)() as $_) {
                $filesCount++;
            }
        }

        // 3. Ensamblar en streaming: documentos + partes + adjuntos directo de su disco.
        $entries = function () use ($docs, $sections, $filesCount, $ownerLabel, $tmpDir, $fileSources) {
            yield ['name' => 'LEEME.html', 'data' => $docs->leeme($this->export, $ownerLabel, $sections, $filesCount)];
            yield ['name' => 'MANIFIESTO.json', 'data' => $docs->manifest($this->export, $ownerLabel, $sections, $filesCount)];
            yield ['name' => 'indice.html', 'data' => $docs->indice()];

            foreach ($sections as $s) {
                yield ['name' => "datos/{$s['key']}.jsonl", 'path' => "{$tmpDir}/datos/{$s['key']}.jsonl"];
            }

            foreach ($fileSources as $source) {
                $disk = Storage::disk($source->disk);
                $prefix = trim($source->prefix, '/');
                foreach (($source->paths)() as $path) {
                    if (! $disk->exists($path)) {
                        continue; // hueco histórico (caso legacy): se refleja en bitácora, no aborta
                    }
                    $stream = $disk->readStream($path);
                    if ($stream === false || $stream === null) {
                        continue;
                    }
                    $name = 'archivos/'.($prefix !== '' ? "{$prefix}/" : '').ltrim($path, '/');
                    yield ['name' => $name, 'stream' => $stream];
                }
            }
        };

        $filename = $this->export->filename($ownerLabel);
        $result = $zip->write($this->export, $filename, $entries());

        // 4. Limpiar tmp y publicar.
        File::deleteDirectory($tmpDir);

        $this->export->update([
            'status' => ExportStatus::Ready,
            'disk' => config('data-export.disk'),
            'path' => $result['path'],
            'bytes_total' => $result['bytes'],
            'files_total' => $filesCount,
            'records_total' => array_sum(array_column($sections, 'count')),
            'expires_at' => now()->addMinutes((int) config('data-export.link_ttl_minutes')),
        ]);

        // La notificación (correo con el enlace) es de la app, no del paquete — la UI de
        // Exclie consulta /status y muestra el botón de descarga con los tiempos visibles.
    }

    public function failed(\Throwable $e): void
    {
        $this->export->update([
            'status' => ExportStatus::Failed,
            'error' => 'Ensamblado: '.$e->getMessage(),
        ]);
        // Los temporales van en claro: se borran también cuando falla, no solo al terminar bien.
        app(PartWriter::class)->discard($this->export);
    }
}
