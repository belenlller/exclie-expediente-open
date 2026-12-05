<?php

namespace App\Domain\Privacy\Services;

use App\Models\Patient;
use App\Models\PatientConsent;
use Illuminate\Validation\ValidationException;

/**
 * P1-3 (2026-11-02): los consentimientos del portal de privacidad ya tienen efecto fuera de la IA.
 * Regla: si el paciente REVOCÓ (o se opuso a) una finalidad, la función se bloquea. Sin decisión registrada se permite,
 * igual que PatientAiPermission, para no romper a los pacientes que aún no pasan por el portal de privacidad.
 *  - telemedicine: agendar teleconsulta o crear la videollamada (LGS 71 Septies).
 *  - share_doctors: que un médico comparta el expediente con otro médico por invitación (PatientShare). El equipo de
 *    la clínica que lo atiende no cuenta: es parte de la atención médica (LFPDPPP art. 9-VI).
 */
final class PatientConsentGate
{
    public const MESSAGES = [
        'telemedicine' => 'El paciente revocó su consentimiento para atención a distancia (telemedicina). Atiéndelo en persona o pídele que lo vuelva a autorizar en «Mi privacidad» de su portal.',
        'share_doctors' => 'El paciente revocó su consentimiento para compartir su expediente con otros médicos. Solo él puede compartirlo desde su portal.',
    ];

    public static function allows(Patient|int $patient, string $purpose): bool
    {
        $status = PatientConsent::query()
            ->where('patient_id', $patient instanceof Patient ? $patient->getKey() : $patient)
            ->where('purpose', $purpose)
            ->value('status');

        return ! in_array($status, [PatientConsent::REVOKED, PatientConsent::OBJECTED], true);
    }

    /** @throws ValidationException */
    public static function ensure(Patient|int $patient, string $purpose, string $field = 'consent'): void
    {
        if (! self::allows($patient, $purpose)) {
            throw ValidationException::withMessages([$field => self::MESSAGES[$purpose] ?? 'El paciente revocó este consentimiento.']);
        }
    }
}
