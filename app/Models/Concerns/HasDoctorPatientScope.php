<?php

namespace App\Models\Concerns;

use App\Models\Scopes\DoctorPatientScope;

/**
 * Trait que adjunta el scope global `DoctorPatientScope` al modelo.
 *
 * Aplica a cualquier modelo cuya propiedad médico↔paciente se rige por
 * la tabla pivot `doctor_patient`. El modelo debe tener una columna
 * `patient_id`, o ser el propio modelo `Patient` (en cuyo caso el scope
 * filtra por la PK del paciente).
 *
 * Para queries explícitas que necesitan ver TODO (super admin tools,
 * jobs background, comandos Artisan, listeners), usar:
 *
 *     $query->withoutGlobalScope(\App\Models\Scopes\DoctorPatientScope::class);
 *     // o el alias práctico:
 *     Patient::withoutDoctorPatientScope()->...
 */
trait HasDoctorPatientScope
{
    public static function bootHasDoctorPatientScope(): void
    {
        static::addGlobalScope(new DoctorPatientScope);
    }

    /**
     * Atajo: query builder sin el scope de doctor_patient.
     *
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public static function withoutDoctorPatientScope()
    {
        return static::query()->withoutGlobalScope(DoctorPatientScope::class);
    }
}
