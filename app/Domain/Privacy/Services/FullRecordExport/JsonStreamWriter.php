<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use RuntimeException;

/**
 * Escribe un JSON en flujo, sin tenerlo completo en memoria, a dos archivos a la vez: el `.json` (el dato, para
 * cualquier programa) y un `.js` con el mismo JSON envuelto en una llamada, que es lo que el visor sin servidor puede
 * cargar con <script> desde file:// (los navegadores no dejan leer un .json local con fetch).
 *
 * Cada elemento de una lista va en su propio renglón: se lee en un editor de texto y se puede procesar por renglón.
 */
final class JsonStreamWriter
{
    private const FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;

    /** @var resource */
    private $json;

    /** @var resource|null */
    private $js;

    /** Pila de niveles abiertos: ['obj'|'arr', ¿ya lleva elementos?]. */
    private array $stack = [];

    private bool $afterKey = false;

    private int $bytes = 0;

    private \HashContext $hash;

    public function __construct(string $jsonPath, ?string $jsPath = null, private readonly string $jsPrefix = '', private readonly string $jsSuffix = '')
    {
        $this->json = self::openFile($jsonPath);
        $this->js = $jsPath !== null ? self::openFile($jsPath) : null;
        $this->hash = hash_init('sha256');
        if ($this->js !== null && $this->jsPrefix !== '') {
            self::put($this->js, $this->jsPrefix);
        }
    }

    public function beginObject(): void
    {
        $this->open('{', 'obj');
    }

    public function endObject(): void
    {
        $this->close('}', 'obj');
    }

    public function beginArray(): void
    {
        $this->open('[', 'arr');
    }

    public function endArray(): void
    {
        $this->close(']', 'arr');
    }

    public function key(string $key): void
    {
        $top = count($this->stack) - 1;
        if ($top < 0 || $this->stack[$top][0] !== 'obj') {
            throw new RuntimeException('Una clave solo va dentro de un objeto.');
        }
        $this->write(($this->stack[$top][1] ? ",\n" : "\n").json_encode($key, self::FLAGS).':');
        $this->stack[$top][1] = true;
        $this->afterKey = true;
    }

    /** Un valor completo (escalar o arreglo ya armado). */
    public function value(mixed $value): void
    {
        $this->separator();
        $this->write(json_encode($value, self::FLAGS));
    }

    /** Atajo: clave y valor. */
    public function field(string $key, mixed $value): void
    {
        $this->key($key);
        $this->value($value);
    }

    /**
     * Cierra los dos archivos.
     *
     * @return array{bytes:int, sha256:string}
     */
    public function finish(): array
    {
        if ($this->stack !== []) {
            throw new RuntimeException('Quedaron niveles sin cerrar en el JSON.');
        }
        $this->write("\n");
        if ($this->js !== null) {
            if ($this->jsSuffix !== '') {
                self::put($this->js, $this->jsSuffix);
            }
            fclose($this->js);
            $this->js = null;
        }
        fclose($this->json);

        return ['bytes' => $this->bytes, 'sha256' => hash_final($this->hash)];
    }

    private function open(string $char, string $kind): void
    {
        $this->separator();
        $this->write($char);
        $this->stack[] = [$kind, false];
    }

    private function close(string $char, string $kind): void
    {
        $level = array_pop($this->stack);
        if ($level === null || $level[0] !== $kind) {
            throw new RuntimeException('Cierre de JSON fuera de orden.');
        }
        $this->write(($level[1] ? "\n" : '').$char);
    }

    /** Coma y salto entre elementos de una lista; nada después de una clave. */
    private function separator(): void
    {
        if ($this->afterKey) {
            $this->afterKey = false;

            return;
        }
        $top = count($this->stack) - 1;
        if ($top < 0) {
            return;
        }
        if ($this->stack[$top][0] === 'arr') {
            $this->write($this->stack[$top][1] ? ",\n" : "\n");
            $this->stack[$top][1] = true;
        }
    }

    private function write(string $chunk): void
    {
        self::put($this->json, $chunk);
        if ($this->js !== null) {
            self::put($this->js, $chunk);
        }
        hash_update($this->hash, $chunk);
        $this->bytes += strlen($chunk);
    }

    /** @return resource */
    private static function openFile(string $path)
    {
        $handle = fopen($path, 'wb');
        if ($handle === false) {
            throw new RuntimeException('No se pudo abrir un archivo de la copia para escribir.');
        }

        return $handle;
    }

    /** @param resource $handle */
    private static function put($handle, string $chunk): void
    {
        if (fwrite($handle, $chunk) !== strlen($chunk)) {
            throw new RuntimeException('No se pudo escribir un archivo de la copia (¿disco lleno?).');
        }
    }
}
