<?php

declare(strict_types=1);

namespace Exclie\DataExport\Contracts;

use Exclie\DataExport\DTO\Section;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Lo único que cada aplicación implementa.
 *
 * El paquete no sabe nada de pacientes, estudios ni recetas: recibe secciones con queries
 * YA ACOTADAS al titular y se encarga del resto (troceado, streaming, manifiesto, entrega).
 *
 * Invariante de seguridad: las queries que devuelve sections() deben venir filtradas por los
 * scopes de visibilidad de la propia aplicación. En Exclie eso es Patient::visibleTo($owner).
 * El paquete NO aplica ningún filtro de autorización por su cuenta — no puede, no conoce el
 * dominio. Si una implementación devuelve una query sin acotar, exporta de más.
 */
interface ExportProfile
{
    /** Nombre legible de lo que se exporta. Aparece en LEEME.html y en la bitácora. */
    public function label(): string;

    /**
     * Secciones a exportar, en orden. Cada una se procesa en su propio job.
     *
     * @return array<int, Section>
     */
    public function sections(Authenticatable $owner): array;

    /**
     * Discos y prefijos donde viven los archivos adjuntos del titular.
     *
     * Exclie tiene cuatro discos configurados (local, public, legacy, gcs). Si uno se omite,
     * la copia queda incompleta sin avisar — por eso es explícito y no adivinado.
     *
     * @return array<int, \Exclie\DataExport\DTO\FileSource>
     */
    public function fileSources(Authenticatable $owner): array;

    /**
     * Nombre del titular para el nombre del archivo y el encabezado del paquete.
     * No debe incluir datos de terceros.
     */
    public function ownerLabel(Authenticatable $owner): string;
}
