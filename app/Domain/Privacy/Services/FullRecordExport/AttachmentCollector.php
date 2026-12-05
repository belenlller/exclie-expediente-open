<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use RuntimeException;

/**
 * Junta los archivos de UN paciente para la copia, sin cargarlos en memoria.
 *
 *  - Cada archivo se resuelve en su disco de origen (public, gcs, legacy_v1, local…). Si el disco es local, el ZIP
 *    lo leerá directo de ahí al cifrar; si es remoto, se copia por flujo a la carpeta de trabajo.
 *  - Dentro del ZIP va con un nombre opaco (`pacientes/00001/archivos/resultados/0003.pdf`): en un ZIP cifrado los
 *    nombres de las entradas NO van cifrados, y el nombre original puede traer el nombre del paciente. El nombre
 *    original va dentro del expediente.json, que sí va cifrado.
 *  - Un archivo que falta en disco no detiene la copia: queda listado con `disponible: false` y su motivo.
 *  - Un mismo archivo referido dos veces se incluye una sola vez.
 *  - Nunca se lista una carpeta: cada archivo entra por el registro que lo muestra en pantalla.
 *
 * Lo que va al ZIP se anota en `pacientes/<carpeta>/.adjuntos.jsonl` (origen absoluto → nombre en el ZIP); la lista
 * legible para el expediente, en `.archivos.jsonl`. Ninguna de las dos se queda en memoria.
 */
final class AttachmentCollector
{
    /** Formatos ya comprimidos: se guardan sin volver a comprimir (más rápido, mismo tamaño). */
    /** Formatos que se conservan con su extensión: ninguno ejecuta código al abrirse desde el visor. */
    private const SAFE_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'avif',
        'jp2', 'mp4', 'mov', 'm4v', 'webm', 'mp3', 'm4a', 'aac', 'ogg', 'wav', 'txt', 'csv', 'doc', 'docx', 'xls', 'xlsx',
        'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'zip', 'gz', 'tgz', '7z', 'rar', 'edf', 'bdf', 'dcm'];

    /** Tipos MIME activos: aunque la extensión parezca inocente, van como `.bin`. */
    private const ACTIVE_MIME_FRAGMENTS = ['html', 'svg', 'javascript', 'ecmascript', 'xml', 'xsl', 'x-shockwave', 'x-php', 'x-sh'];

    private const STORED = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'heif', 'pdf', 'zip', 'gz', 'tgz', '7z', 'rar',
        'mp4', 'mov', 'm4v', 'webm', 'mp3', 'm4a', 'aac', 'ogg', 'docx', 'xlsx', 'pptx', 'jp2', 'avif'];

    private string $stagingDir = '';

    private string $folder = '';

    /** @var resource|null */
    private $zipList = null;

    /** @var resource|null */
    private $refList = null;

    private int $seq = 0;

    /** @var array<string, array> origen ya agregado → su referencia */
    private array $seen = [];

    private int $count = 0;

    private int $missing = 0;

    private int $bytes = 0;

    public function begin(string $stagingDir, string $folder): void
    {
        $this->stagingDir = $stagingDir;
        $this->folder = $folder;
        $this->seq = 0;
        $this->seen = [];
        $this->count = $this->missing = $this->bytes = 0;
        $dir = $this->patientDir();
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('No se pudo crear la carpeta del paciente en la copia.');
        }
        $this->zipList = fopen($dir.'/.adjuntos.jsonl', 'wb') ?: throw new RuntimeException('No se pudo abrir la lista de adjuntos.');
        $this->refList = fopen($dir.'/.archivos.jsonl', 'wb') ?: throw new RuntimeException('No se pudo abrir la lista de archivos.');
    }

    /**
     * Un archivo guardado en un disco. `$candidates` = lista de ['disk' => ..., 'path' => ...] o ['abs' => ...]; gana
     * el primero que exista.
     *
     * @param  list<array{disk?:string, path?:?string, abs?:?string}>  $candidates
     * @return array<string, mixed> referencia para el expediente
     */
    public function add(string $category, array $candidates, ?string $originalName, ?string $mime, string $origin): array
    {
        $candidates = array_values(array_filter($candidates, fn ($c) => ! empty($c['path']) || ! empty($c['abs'])));
        if ($candidates === []) {
            return $this->missingRef($category, $originalName, $mime, $origin, 'sin ruta registrada');
        }

        foreach ($candidates as $candidate) {
            $key = isset($candidate['abs']) ? 'abs:'.$candidate['abs'] : ($candidate['disk'] ?? '').':'.$candidate['path'];
            if (isset($this->seen[$key])) {
                return $this->seen[$key] + ['origen' => $origin, 'repetido' => true];
            }
            $resolved = $this->resolve($candidate, $category, $originalName, $mime);
            if ($resolved !== null) {
                $ref = $this->include($category, $resolved['abs'], $resolved['zip'], $originalName ?? basename((string) ($candidate['path'] ?? $candidate['abs'])), $mime, $origin);

                return $this->seen[$key] = $ref;
            }
        }

        return $this->missingRef($category, $originalName, $mime, $origin, 'el archivo no está en el servidor');
    }

    /** Un archivo que se genera al armar la copia (PDF de un documento emitido). */
    public function addGenerated(string $category, string $contents, string $extension, string $originalName, string $origin): array
    {
        $zip = $this->zipName($category, $extension);
        $abs = $this->stagingDir.'/'.$zip;
        $this->ensureParent($abs);
        if (file_put_contents($abs, $contents) !== strlen($contents)) {
            throw new RuntimeException('No se pudo escribir un archivo generado de la copia (¿disco lleno?).');
        }

        return $this->include($category, $abs, $zip, $originalName, 'application/'.$extension, $origin, generated: true);
    }

    public function missingRef(string $category, ?string $originalName, ?string $mime, string $origin, string $reason): array
    {
        $this->missing++;
        $ref = [
            'ruta' => null,
            'categoria' => $category,
            'nombre_original' => $originalName,
            'tipo' => $mime,
            'disponible' => false,
            'motivo' => $reason,
            'origen' => $origin,
        ];
        $this->writeLine($this->refList, $ref);

        return $ref;
    }

    /** @return array{archivos:int, faltantes:int, bytes:int} */
    public function finish(): array
    {
        foreach ([$this->zipList, $this->refList] as $handle) {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
        $this->zipList = $this->refList = null;
        $this->seen = [];

        return ['archivos' => $this->count, 'faltantes' => $this->missing, 'bytes' => $this->bytes];
    }

    public function refListPath(): string
    {
        return $this->patientDir().'/.archivos.jsonl';
    }

    public static function safeRelative(string $path): bool
    {
        return $path !== ''
            && ! str_contains($path, "\0")
            && ! str_starts_with($path, '/')
            && ! str_contains($path, '://')
            && ! in_array('..', explode('/', str_replace('\\', '/', $path)), true);
    }

    /** @return array{abs:string, zip:?string}|null */
    private function resolve(array $candidate, string $category, ?string $originalName, ?string $mime): ?array
    {
        if (isset($candidate['abs'])) {
            $real = realpath((string) $candidate['abs']);
            $root = realpath(storage_path('app'));

            return $real !== false && $root !== false && str_starts_with($real, $root.'/') && is_file($real) && is_readable($real)
                ? ['abs' => $real, 'zip' => null]
                : null;
        }

        $path = (string) $candidate['path'];
        if (! self::safeRelative($path)) {
            return null;
        }
        try {
            $disk = Storage::disk((string) $candidate['disk']);
            if ($disk->getAdapter() instanceof LocalFilesystemAdapter) {
                $abs = $disk->path($path);

                return is_file($abs) && is_readable($abs) ? ['abs' => $abs, 'zip' => null] : null;
            }

            // Disco remoto: se copia por flujo a la carpeta de trabajo (nunca a memoria).
            if (! $disk->exists($path)) {
                return null;
            }
            $in = $disk->readStream($path);
            if (! is_resource($in)) {
                return null;
            }
            $zip = $this->zipName($category, self::extension($originalName, $path, $mime));
            $abs = $this->stagingDir.'/'.$zip;
            $this->ensureParent($abs);
            $out = fopen($abs, 'wb');
            if ($out === false) {
                fclose($in);

                return null;
            }
            $copied = stream_copy_to_stream($in, $out);
            fclose($in);
            fclose($out);

            return $copied === false ? null : ['abs' => $abs, 'zip' => $zip];
        } catch (\Throwable) {
            return null;
        }
    }

    private function include(string $category, string $abs, ?string $zip, ?string $originalName, ?string $mime, string $origin, bool $generated = false): array
    {
        $zip ??= $this->zipName($category, self::extension($originalName, $abs, $mime));
        $size = (int) filesize($abs);
        $extension = strtolower(pathinfo($zip, PATHINFO_EXTENSION));
        $sha256 = hash_file('sha256', $abs) ?: null;

        $this->writeLine($this->zipList, [
            'z' => $zip,
            's' => $abs,
            'c' => in_array($extension, self::STORED, true) ? 0 : 1,
            'b' => $size,
            'h' => $sha256,
        ]);

        $ref = [
            'ruta' => $zip,
            'categoria' => $category,
            'nombre_original' => $originalName,
            'tipo' => $mime,
            'bytes' => $size,
            'sha256' => $sha256,
            'disponible' => true,
            'origen' => $origin,
        ];
        if ($generated) {
            $ref['generado_al_exportar'] = true;
        }
        $this->writeLine($this->refList, $ref);
        $this->count++;
        $this->bytes += $size;

        return $ref;
    }

    private function zipName(string $category, string $extension): string
    {
        $category = preg_replace('/[^a-z0-9-]/', '', strtolower($category)) ?: 'otros';

        return sprintf('pacientes/%s/archivos/%s/%04d.%s', $this->folder, $category, ++$this->seq, $extension);
    }

    /**
     * Extensión con la que el archivo va en la copia. Solo se conserva si es de una lista blanca de formatos que un
     * navegador no ejecuta (documentos, imágenes, audio y video); HTML, SVG, JavaScript, XML y cualquier otra cosa van
     * como `.bin`, que se descarga y no se abre en el contexto del visor. El nombre original sigue en el expediente.
     */
    public static function extension(?string $originalName, string $path, ?string $mime = null): string
    {
        $mime = strtolower(trim((string) $mime));
        foreach (self::ACTIVE_MIME_FRAGMENTS as $fragment) {
            if ($mime !== '' && str_contains($mime, $fragment)) {
                return 'bin';
            }
        }
        foreach ([$originalName, $path] as $name) {
            $ext = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
            if ($ext !== '') {
                return in_array($ext, self::SAFE_EXTENSIONS, true) ? $ext : 'bin';
            }
        }

        return 'bin';
    }

    private function patientDir(): string
    {
        return $this->stagingDir.'/pacientes/'.$this->folder;
    }

    private function ensureParent(string $abs): void
    {
        $dir = dirname($abs);
        if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('No se pudo crear una carpeta de la copia.');
        }
    }

    /** @param resource|null $handle */
    private function writeLine($handle, array $data): void
    {
        if (! is_resource($handle)) {
            throw new RuntimeException('La lista de archivos de la copia no está abierta.');
        }
        $line = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
        if (fwrite($handle, $line) !== strlen($line)) {
            throw new RuntimeException('No se pudo escribir la lista de archivos (¿disco lleno?).');
        }
    }
}
