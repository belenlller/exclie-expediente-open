<?php

namespace App\Domain\Clinical\Exceptions;

use RuntimeException;

/**
 * Se intentó escribir en Google Healthcare (STOW-RS o FHIR) con la copia a Google apagada
 * (services.google_healthcare.write_enabled = false, decisión de producto 2026-11-09: Google es reserva).
 */
class HealthcareWritesDisabledException extends RuntimeException
{
    public const MESSAGE = 'La copia a Google Healthcare está desactivada.';

    public function __construct(string $message = self::MESSAGE)
    {
        parent::__construct($message);
    }
}
