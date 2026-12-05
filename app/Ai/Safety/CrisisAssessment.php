<?php

declare(strict_types=1);

namespace App\Ai\Safety;

/**
 * Resultado de la compuerta de crisis para UN mensaje del paciente.
 * `matches` guarda los fragmentos que dispararon la detección (para la
 * bitácora y la marca de prioridad de la sesión; nunca se muestran al
 * paciente).
 */
final class CrisisAssessment
{
    public function __construct(
        public readonly string $level,
        public readonly array $matches = [],
    ) {}

    public function isCrisis(): bool
    {
        return $this->level === CrisisGate::CRISIS;
    }

    public function isElevated(): bool
    {
        return $this->level === CrisisGate::ELEVATED;
    }
}
