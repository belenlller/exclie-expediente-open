<?php

namespace App\Domain\Clinical\Exceptions;

use RuntimeException;

/**
 * Falla al generar un reporte radiológico con IA.
 *
 * $warming = true cuando el endpoint Vertex (scale-to-zero) está despertando:
 * no es un error del usuario ni del sistema, solo hay que esperar 2-5 min.
 */
class RadiologyGenerationException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly bool $warming = false,
    ) {
        parent::__construct($message);
    }
}
