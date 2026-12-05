<?php

declare(strict_types=1);

namespace Exclie\DataExport\Services;

use Exclie\DataExport\DTO\Section;
use Exclie\DataExport\Models\DataExport;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Escribe UNA sección a una parte suelta, en streaming.
 *
 * Formato: JSON Lines (un objeto por renglón) y no un array único. Permite escribir sin tener
 * la sección completa en memoria, y leer igual — que es lo que necesita el visor local para
 * abrir un expediente grande sin tumbar el navegador.
 *
 * Las partes viven en un directorio temporal local; FinalizeExport las envuelve en el ZIP y
 * las borra. Junto a cada parte queda un {key}.meta.json con conteo, sha256 y bytes — la
 * materia prima del MANIFIESTO.
 */
class PartWriter
{
    public function __construct(private readonly Redactor $redactor) {}

    /** @return array{count:int, sha256:string, bytes:int} */
    public function writeSection(DataExport $export, Section $section): array
    {
        $dir = $this->tmpDir($export).'/datos';
        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio temporal: {$dir}");
        }

        $path = "{$dir}/{$section->key}.jsonl";
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir la parte para escritura: {$path}");
        }

        $hash = hash_init('sha256');
        $count = 0;
        $bytes = 0;

        try {
            // lazyById y NUNCA get(): una sección puede traer cientos de miles de filas.
            $query = ($section->query)();

            foreach ($query->lazyById($section->chunkSize) as $model) {
                $row = $section->transform !== null
                    ? ($section->transform)($model)
                    : $model->toArray();

                // Última red, siempre — aunque el transform sea de terceros.
                $row = $this->redactor->scrub($row);

                // JSON_UNESCAPED_UNICODE: los nombres llevan acentos y ñ, y este archivo lo
                // abrirá un humano. Sin eso queda ilegible en crudo.
                $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($line === false) {
                    // Fila con binario no-UTF8 (p. ej. blob legacy). No tumbar el respaldo
                    // completo por una fila: sustituir el contenido inválido y seguir.
                    $line = json_encode(
                        $this->redactor->scrub($this->utf8Safe($row)),
                        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    );
                    if ($line === false) {
                        continue;
                    }
                }
                $line .= "\n";

                hash_update($hash, $line);
                $written = fwrite($handle, $line);
                if ($written === false) {
                    throw new RuntimeException("fwrite falló en {$path} (¿disco lleno?)");
                }
                $bytes += $written;
                $count++;
            }
        } finally {
            fclose($handle);
        }

        $meta = [
            'key' => $section->key,
            'count' => $count,
            'sha256' => hash_final($hash),
            'bytes' => $bytes,
        ];

        file_put_contents("{$dir}/{$section->key}.meta.json", json_encode($meta));

        return $meta;
    }

    /**
     * Borra lo que una exportación fallida dejó en disco: las partes en claro (JSON Lines con datos clínicos) y el ZIP
     * a medias. Lo llaman los failed() de los tres jobs; antes solo se borraba al terminar bien (FinalizeExport) y una
     * falla dejaba el expediente en claro en storage/app/data-export-tmp hasta que alguien lo notara.
     */
    public function discard(DataExport $export): void
    {
        File::deleteDirectory($this->tmpDir($export));

        if ((string) $export->uuid === '') {
            return;
        }
        try {
            $disk = Storage::disk((string) ($export->disk ?? config('data-export.disk')));
            $packageDir = trim((string) config('data-export.path'), '/').'/'.$export->uuid;
            if ($disk->exists($packageDir)) {
                $disk->deleteDirectory($packageDir);
            }
        } catch (\Throwable) {
            // Sin disco disponible no hay ZIP que borrar; las partes en claro ya se borraron arriba.
        }
    }

    /**
     * Directorio temporal de trabajo de UNA exportación. Local a propósito: los jobs de la
     * cadena corren en el mismo servidor y solo pasan por aquí texto (JSONL + HTML); los
     * adjuntos pesados se streamean directo del disco origen al ZIP en FinalizeExport.
     */
    public function tmpDir(DataExport $export): string
    {
        return storage_path('app/data-export-tmp/'.$export->uuid);
    }

    /** Sustituye recursivamente strings con bytes no-UTF8 para no perder la fila entera. */
    private function utf8Safe(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_array($v)) {
                $row[$k] = $this->utf8Safe($v);
            } elseif (is_string($v) && ! mb_check_encoding($v, 'UTF-8')) {
                $row[$k] = '[contenido binario omitido: '.strlen($v).' bytes]';
            }
        }

        return $row;
    }
}
