<?php

declare(strict_types=1);

namespace Exclie\DataExport\DTO;

use Closure;

/**
 * Un origen de archivos adjuntos del titular.
 *
 * Se declara por disco para no adivinar: en Exclie hay cuatro (local, public, legacy, gcs) y
 * omitir uno deja la copia incompleta en silencio.
 */
final readonly class FileSource
{
    /**
     * @param  string   $disk   Nombre del disco de Laravel
     * @param  Closure  $paths  fn (): iterable<string> — rutas de ESTE titular, ya acotadas.
     *                          Debe ser perezoso (generator): un médico de imagenología puede
     *                          tener decenas de miles de archivos.
     * @param  string   $prefix Carpeta destino dentro de archivos/ en el ZIP
     */
    public function __construct(
        public string $disk,
        public Closure $paths,
        public string $prefix = '',
    ) {}
}
