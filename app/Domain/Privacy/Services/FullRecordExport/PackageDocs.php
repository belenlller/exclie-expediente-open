<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use App\Models\FullRecordExport;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Lo que va junto a los datos para que la copia se entienda y se abra sin Exclie: el visor (index.html y visor/), el
 * índice de pacientes, LEEME.txt, COMO-ABRIR.txt (el único archivo sin cifrar, sin datos de nadie), la ficha de la
 * exportación y el MANIFIESTO con la huella SHA-256 de cada archivo.
 */
final class PackageDocs
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT;

    public const UNENCRYPTED = 'COMO-ABRIR.txt';

    /**
     * Escribe todo en la carpeta de trabajo, salvo el manifiesto (writeManifest, al final).
     *
     * @return array<string, mixed> la ficha de la exportación
     */
    public function write(FullRecordExport $export, ExportScope $scope, string $staging): array
    {
        $resources = resource_path('views/copia-completa');
        $this->copy("{$resources}/visor/index.html", "{$staging}/index.html");
        $this->copy("{$resources}/visor/visor.css", "{$staging}/visor/visor.css");
        $this->copy("{$resources}/visor/visor.js", "{$staging}/visor/visor.js");
        $this->copy("{$resources}/".self::UNENCRYPTED, "{$staging}/".self::UNENCRYPTED);

        $patients = $this->indexEntries($staging);
        $totals = [
            'pacientes' => count($patients),
            'registros' => (int) array_sum(array_column($patients, 'registros')),
            'archivos' => (int) array_sum(array_column($patients, 'archivos')),
            'archivos_faltantes' => (int) array_sum(array_column($patients, 'archivos_faltantes')),
        ];
        $organization = DB::table('organizations')->where('id', $scope->organizationId)->value('name');

        $ficha = [
            'formato' => 'exclie-copia-completa',
            'version_formato' => (string) config('copia-completa.format_version'),
            'generado_en' => now()->utc()->toIso8601String(),
            'usuario' => $scope->user->name,
            'establecimiento' => $organization,
            'alcance' => $scope->kind,
            'alcance_legible' => $scope->label(),
            'parte' => (int) $export->part,
            'partes' => (int) $export->parts_total,
            'cifrado' => 'ZIP con AES-256 al estilo WinZip (AE-1; AE-2 en entradas de menos de 20 bytes); solo COMO-ABRIR.txt va sin cifrar',
            'totales' => $totals,
        ];

        $this->put("{$staging}/datos/exportacion.json", json_encode($ficha, self::FLAGS));
        $index = $ficha + ['pacientes' => $patients];
        $this->put("{$staging}/datos/indice.json", json_encode($index, self::FLAGS));
        $this->put("{$staging}/visor/indice.js", 'ExclieCopia.indice('.json_encode($index, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE).");\n");

        $leeme = strtr((string) file_get_contents("{$resources}/LEEME.txt"), [
            '{{generada}}' => now()->utc()->format('Y-m-d H:i'),
            '{{usuario}}' => (string) $scope->user->name,
            '{{establecimiento}}' => (string) ($organization ?? '—'),
            '{{alcance}}' => $scope->label(),
            '{{parte}}' => (int) $export->part.' de '.(int) $export->parts_total,
            '{{pacientes}}' => number_format($totals['pacientes']),
            '{{registros}}' => number_format($totals['registros']),
            '{{archivos}}' => number_format($totals['archivos']),
            '{{faltantes}}' => number_format($totals['archivos_faltantes']),
            '{{version}}' => (string) config('copia-completa.format_version'),
        ]);
        $this->put("{$staging}/LEEME.txt", $leeme);

        return $ficha;
    }

    /**
     * MANIFIESTO.json: cada entrada del ZIP con su tamaño y SHA-256. Se escribe en flujo (puede haber decenas de miles
     * de archivos) y las huellas de los adjuntos se reutilizan de su lista (no se vuelven a leer).
     *
     * @param  iterable<array{z:string, b:int, h:?string}>  $entries
     */
    public function writeManifest(string $staging, FullRecordExport $export, iterable $entries): void
    {
        $w = new JsonStreamWriter("{$staging}/MANIFIESTO.json");
        $w->beginObject();
        $w->field('formato', 'exclie-copia-completa');
        $w->field('version_formato', (string) config('copia-completa.format_version'));
        $w->field('copia', $export->uuid);
        $w->field('generado_en', now()->utc()->toIso8601String());
        $w->field('algoritmo', 'sha256');
        $w->key('archivos');
        $w->beginArray();
        foreach ($entries as $entry) {
            $w->value(['ruta' => $entry['z'], 'bytes' => $entry['b'], 'sha256' => $entry['h']]);
        }
        $w->endArray();
        $w->endObject();
        $w->finish();
    }

    /** @return list<array<string, mixed>> resumen de cada paciente escrito (el último gana si un lote se repitió) */
    private function indexEntries(string $staging): array
    {
        $byFolder = [];
        $file = "{$staging}/.indice.jsonl";
        if (is_file($file)) {
            $handle = fopen($file, 'rb');
            while ($handle !== false && ($line = fgets($handle)) !== false) {
                $entry = json_decode($line, true);
                if (is_array($entry) && isset($entry['carpeta'])) {
                    $byFolder[$entry['carpeta']] = $entry;
                }
            }
            if ($handle !== false) {
                fclose($handle);
            }
        }
        ksort($byFolder, SORT_NATURAL);

        return array_values($byFolder);
    }

    private function copy(string $from, string $to): void
    {
        $this->ensureDir(dirname($to));
        if (! copy($from, $to)) {
            throw new RuntimeException('No se pudo copiar un archivo del visor a la copia.');
        }
    }

    private function put(string $path, string $contents): void
    {
        $this->ensureDir(dirname($path));
        if (file_put_contents($path, $contents) !== strlen($contents)) {
            throw new RuntimeException('No se pudo escribir un archivo de la copia (¿disco lleno?).');
        }
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('No se pudo crear una carpeta de la copia.');
        }
    }
}
