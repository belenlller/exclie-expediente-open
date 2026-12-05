<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use App\Models\FullRecordExport;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

/**
 * Sella la copia: un solo ZIP cifrado con AES-256 al estilo WinZip, que abren 7-Zip en Windows, `tar` (libarchive) en
 * Mac y 7z o bsdtar en Linux. libzip escribe AE-1 (AE-2 solo en entradas de menos de 20 bytes) y no deja elegir: en
 * AE-1 el CRC-32 del contenido queda visible. Sin la contraseña se ven los nombres de las entradas (opacos: número de
 * carpeta y de archivo), cuántas hay, su tamaño original y comprimido, su fecha y su CRC-32; no su contenido. Lo único
 * sin cifrar es COMO-ABRIR.txt, que no trae datos de nadie.
 *
 * Memoria: ZipArchive (libzip) solo registra las rutas al agregar; lee cada archivo de su disco en el momento de
 * escribir, por flujo. Ni los adjuntos ni el ZIP pasan completos por la memoria de PHP. libzip escribe a un temporal
 * junto al destino y lo renombra al cerrar: en disco nunca hay dos copias del paquete.
 *
 * Disco: antes de cerrar se calcula el tamaño máximo del paquete (suma de todo lo que entra, sin compresión, más
 * encabezados) y se compara con el espacio libre y la reserva; si no cabe, no se empieza a escribir.
 */
final class PackageSealer
{
    /** Encabezados ZIP + sobrecarga AES por entrada (sal, verificador y HMAC), redondeado hacia arriba. */
    private const PER_ENTRY = 256;

    public function __construct(private readonly PackageStorage $storage, private readonly PackageDocs $docs) {}

    /**
     * @param  callable(float):void  $progress  avance del cifrado, de 0 a 1
     * @return array{file:string, bytes:int}
     */
    public function seal(FullRecordExport $export, string $staging, #[\SensitiveParameter] string $password, callable $progress): array
    {
        $workDir = $export->workDir();
        $part = "{$workDir}/paquete.zip.part";
        $final = "{$workDir}/".$export->downloadName();

        // 1. Manifiesto: generados de la carpeta de trabajo + adjuntos de cada paciente.
        $this->docs->writeManifest($staging, $export, $this->entries($staging, withManifest: false, hash: true));

        // 2. ¿Cabe?
        $upperBound = 0;
        $count = 0;
        foreach ($this->entries($staging, withManifest: true) as $entry) {
            $upperBound += $entry['b'] + self::PER_ENTRY + 2 * strlen($entry['z']);
            $count++;
        }
        $upperBound += 65536;
        $refusal = $this->storage->refusal($upperBound, $export->id);
        if ($refusal !== null) {
            throw new PackageRefusedException($refusal);
        }

        // 3. Cifrar.
        @unlink($part);
        $zip = new ZipArchive;
        $opened = $zip->open($part, ZipArchive::CREATE | ZipArchive::EXCL);
        if ($opened !== true) {
            throw new RuntimeException("No se pudo crear el ZIP (código {$opened}).");
        }

        if (! $zip->addFile("{$staging}/".PackageDocs::UNENCRYPTED, PackageDocs::UNENCRYPTED)) {
            throw new RuntimeException('No se pudo agregar COMO-ABRIR.txt al ZIP.');
        }
        foreach ($this->entries($staging, withManifest: true) as $entry) {
            if ($entry['z'] === PackageDocs::UNENCRYPTED) {
                continue;
            }
            if (! is_readable($entry['s'])) {
                throw new RuntimeException('Un archivo de la copia dejó de estar disponible mientras se armaba.');
            }
            if (! $zip->addFile($entry['s'], $entry['z'])
                || ! $zip->setEncryptionName($entry['z'], ZipArchive::EM_AES_256, $password)) {
                throw new RuntimeException('No se pudo agregar un archivo cifrado al ZIP.');
            }
            if (($entry['c'] ?? 1) === 0) {
                $zip->setCompressionName($entry['z'], ZipArchive::CM_STORE);
            }
        }

        $zip->registerProgressCallback(0.02, function (float $rate) use ($progress) {
            $progress($rate);
        });

        if (! $zip->close()) {
            @unlink($part);
            throw new RuntimeException('No se pudo cerrar el ZIP: '.$zip->getStatusString());
        }
        if (! rename($part, $final)) {
            @unlink($part);
            throw new RuntimeException('No se pudo dejar el ZIP en su lugar.');
        }
        @chmod($final, 0600);

        return ['file' => basename($final), 'bytes' => (int) filesize($final)];
    }

    /**
     * Cada entrada del ZIP: [z = nombre en el ZIP, s = origen absoluto, b = bytes, h = sha256, c = 1 comprimir / 0 no].
     *
     * @return \Generator<int, array{z:string, s:string, b:int, h:?string, c:int}>
     */
    public function entries(string $staging, bool $withManifest, bool $hash = false): \Generator
    {
        $prefix = strlen($staging) + 1;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($staging, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            if (! $file->isFile()) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($file->getPathname(), $prefix));
            // Ocultos (listas internas) y adjuntos (salen de su lista, abajo) no se recorren aquí.
            if (str_starts_with(basename($relative), '.') || preg_match('#^pacientes/[^/]+/archivos/#', $relative)) {
                continue;
            }
            if ($relative === 'MANIFIESTO.json' && ! $withManifest) {
                continue;
            }
            yield ['z' => $relative, 's' => $file->getPathname(), 'b' => (int) $file->getSize(), 'h' => $hash ? (hash_file('sha256', $file->getPathname()) ?: null) : null, 'c' => 1];
        }

        foreach (glob("{$staging}/pacientes/*/.adjuntos.jsonl") ?: [] as $list) {
            $handle = fopen($list, 'rb');
            if ($handle === false) {
                throw new RuntimeException('No se pudo leer la lista de adjuntos de un paciente.');
            }
            while (($line = fgets($handle)) !== false) {
                $entry = json_decode($line, true);
                if (is_array($entry) && isset($entry['z'], $entry['s'])) {
                    yield ['z' => (string) $entry['z'], 's' => (string) $entry['s'], 'b' => (int) ($entry['b'] ?? 0), 'h' => $entry['h'] ?? null, 'c' => (int) ($entry['c'] ?? 1)];
                }
            }
            fclose($handle);
        }
    }
}
