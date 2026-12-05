<?php

declare(strict_types=1);

namespace App\Ai\Privacy;

use App\Domain\Privacy\Services\PatientAiPermission;
use App\Models\Patient;

/**
 * Compuerta única de oposición del paciente al uso de IA. Todo servicio que
 * manda datos de un paciente a un modelo la consulta ANTES de llamar; si el
 * paciente se opuso, no hay llamada y el médico ve MESSAGE.
 */
class PatientAiGuard
{
    public const MESSAGE = 'El paciente se opuso al uso de IA en su expediente.';

    public function allows(?Patient $patient): bool
    {
        return $patient === null || PatientAiPermission::allows($patient);
    }

    /**
     * @throws PatientAiOptOutException
     */
    public function ensure(?Patient $patient): void
    {
        if (! $this->allows($patient)) {
            throw new PatientAiOptOutException(self::MESSAGE);
        }
    }

    /**
     * Atajo para servicios sin inyección de dependencias.
     */
    public static function check(?Patient $patient): void
    {
        app(self::class)->ensure($patient);
    }
}
