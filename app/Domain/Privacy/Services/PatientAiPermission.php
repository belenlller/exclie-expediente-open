<?php

namespace App\Domain\Privacy\Services;

use App\Models\Patient;
use App\Models\PatientConsent;

/**
 * ¿Se puede usar IA con el expediente de este paciente? No, si se opuso al tratamiento con IA (LFPDPPP 2025
 * art. 26-II) o revocó su consentimiento de IA desde el portal. Sin decisión registrada: sí (comportamiento actual).
 * Contrato compartido con los servicios de IA (Residente, MIP, Acompañante): no cambiar ruta ni firma.
 */
final class PatientAiPermission
{
    public static function allows(Patient $patient): bool
    {
        $status = PatientConsent::query()
            ->where('patient_id', $patient->getKey())
            ->where('purpose', 'ai')
            ->value('status');

        return ! in_array($status, [PatientConsent::REVOKED, PatientConsent::OBJECTED], true);
    }
}
