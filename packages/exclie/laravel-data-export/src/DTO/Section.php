<?php

declare(strict_types=1);

namespace Exclie\DataExport\DTO;

use Closure;

/**
 * Una sección del respaldo: "pacientes", "consultas", "recetas".
 *
 * La query llega como Closure y no como Builder porque las secciones viajan serializadas
 * entre jobs; se resuelve dentro del job, ya con el titular en contexto.
 */
final readonly class Section
{
    /**
     * @param  string   $key        Carpeta dentro de datos/ (snake_case, sin acentos)
     * @param  Closure  $query      fn (): \Illuminate\Database\Eloquent\Builder — YA acotada al titular
     * @param  Closure|null $transform  fn (Model): array — mapea al modelo intermedio.
     *                              Si es null se usa toArray(), lo cual sirve para arrancar
     *                              pero NO es el destino: el modelo intermedio versionado es
     *                              lo que después permite emitir CDA y TXT/CIF sin rehacer
     *                              el barrido. Ver README → "Contenido del paquete".
     * @param  int      $chunkSize  Filas por job. Ajustar si una sección tiene filas pesadas.
     */
    public function __construct(
        public string $key,
        public Closure $query,
        public ?Closure $transform = null,
        public int $chunkSize = 500,
    ) {}
}
