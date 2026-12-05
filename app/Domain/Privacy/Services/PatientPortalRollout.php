<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Signing\Services\ComplianceRollout;
use App\Models\Patient;
use App\Models\User;

/**
 * Dos compuertas distintas del portal Cumplimiento 2026:
 *
 *  - Bóveda (documentos firmados, mi copia, mi privacidad, quién vio mi expediente): abierta a TODOS los pacientes
 *    desde 2026-11-09 por decisión de producto; ya no depende del médico. Métodos `vault*`.
 *  - Reaceptación obligatoria del aviso de privacidad al entrar (EnsureLegalDocumentsAccepted) y aviso simplificado:
 *    siguen en despliegue gradual, solo cuando el médico titular (doctor_patient.role = owner) tiene el flag de
 *    ComplianceRollout. Métodos `enabledFor*` y `patientFor`.
 */
final class PatientPortalRollout
{
    public static function enabledForPatient(?Patient $patient): bool
    {
        if (! $patient) {
            return false;
        }

        return $patient->ownerDoctors()->get()->contains(fn (User $owner) => ComplianceRollout::enabledFor($owner));
    }

    /** Cuenta de paciente: basta con que uno de sus expedientes tenga un titular con el flag. */
    public static function enabledForUser(?User $user): bool
    {
        if (! $user || ! $user->hasRole('Paciente')) {
            return false;
        }

        return $user->patientRecords()->get()->contains(fn (Patient $p) => self::enabledForPatient($p));
    }

    /** La Bóveda existe para toda cuenta de paciente. */
    public static function vaultEnabledForUser(?User $user): bool
    {
        return $user !== null && $user->hasRole('Paciente');
    }

    /** Expediente de la Bóveda para la cuenta (mismo criterio que PatientPortalController), sin flag. */
    public static function vaultPatientFor(User $user): ?Patient
    {
        if (! self::vaultEnabledForUser($user)) {
            return null;
        }

        return $user->primaryPatientRecord($user->current_organization_id) ?? $user->primaryPatientRecord();
    }

    /** Expediente del portal para la cuenta (mismo criterio que PatientPortalController) con el flag activo. */
    public static function patientFor(User $user): ?Patient
    {
        $patient = $user->primaryPatientRecord($user->current_organization_id) ?? $user->primaryPatientRecord();

        return self::enabledForPatient($patient) ? $patient : null;
    }
}
