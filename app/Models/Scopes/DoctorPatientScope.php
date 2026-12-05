<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Global scope que filtra modelos por doctor_patient — única fuente de
 * verdad de propiedad médico↔paciente en Exclie.
 *
 * Defensa en profundidad ante el bug histórico donde
 * `consultations.doctor_id` quedó mal asignado en datos legacy v1
 * (apuntaba a la recepcionista que capturó la consulta, no al médico
 * titular).
 *
 * Lógica:
 *  - Si NO hay user autenticado → no filtra (jobs, comandos, seeders).
 *  - Si user es Super Admin / Administrador → no filtra (ven todo).
 *  - Otros usuarios (Médico, Asistente, Enfermería, Recepción, etc.) →
 *    solo ven registros cuyo `patient_id` aparece en `doctor_patient`
 *    para el `user_id` actual o para los principales del equipo del que
 *    son miembros (`doctor_team_members`).
 *
 * Override:
 *   $query->withoutGlobalScope(\App\Models\Scopes\DoctorPatientScope::class);
 *
 * Uso recomendado: vía el trait `App\Models\Concerns\HasDoctorPatientScope`.
 */
class DoctorPatientScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! Auth::check()) {
            return;
        }

        /** @var \App\Models\User $user */
        $user = Auth::user();

        // Super Admin / Administrador ven todo dentro de su organización.
        // Esos roles ya manejan su propio filtrado de organización en otras capas.
        if (method_exists($user, 'hasRole') && $user->hasRole(['Super Admin', 'Administrador'])) {
            return;
        }

        // Recepción / Asistente / Enfermería: ya cubren su visibilidad vía
        // teamPrincipalIds más abajo. El backfill 2026-05-06 vinculó las
        // recepciones legacy con su médico principal en doctor_team_members.

        $userId = (int) $user->id;

        // Rama "self-patient access": un user con rol Paciente ve su propio
        // expediente vía la FK patients.user_id (refactor #1, 2026-05-13).
        // El scope sigue aplicando — solo añadimos OR para autorizar los
        // patient_id propios del user. NO bypass total: si la FK está sin
        // poblar, el scope corta como con cualquier otro usuario.
        $selfPatientIds = [];
        if (method_exists($user, 'hasRole') && $user->hasRole('Paciente')) {
            $selfPatientIds = DB::table('patients')
                ->where('user_id', $userId)
                ->pluck('id')
                ->all();
        }

        // IDs autorizados: el propio user + principales del equipo
        // donde el user es miembro activo.
        $teamPrincipalIds = DB::table('doctor_team_members')
            ->where('member_user_id', $userId)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id')
            ->all();

        $authorizedUserIds = array_values(array_unique(array_merge([$userId], $teamPrincipalIds)));

        $table = $builder->getModel()->getTable();
        $patientColumn = $this->resolvePatientColumn($model);
        $allowNullPatient = $this->allowsNullPatient($model);
        $userColumn = $this->resolveUserColumn($model);
        $creatorColumn = $this->resolveCreatorColumn($model);
        $isAppointment = $model instanceof \App\Models\Appointment;

        // Doctor IDs del Doctor model que corresponden a los usuarios autorizados.
        // Se usa para Appointment.doctor_id, donde una cita asignada al médico
        // legítimamente debe ser visible aunque el paciente no esté en pivot
        // (caso típico legacy: paciente cuya MODE asignó a otro médico).
        $authorizedDoctorIds = [];
        if ($isAppointment) {
            $authorizedDoctorIds = DB::table('doctors')
                ->whereIn('user_id', $authorizedUserIds)
                ->pluck('id')
                ->all();
        }

        // Construcción del WHERE compuesto:
        //   (a) EXISTS pivot doctor_patient con user_id autorizado
        //   (b) [opcional] creator column (created_by_user_id) en autorizados
        //       — fallback para flujo "acabo de crear este paciente y aún no
        //       hay pivot owner insertado"
        //   (c) [opcional] columna de usuario (Appointment.user_id) cuando
        //       patient_id es NULL — bloqueos de horario sin paciente
        //   (d) [Appointment] OR appointments.doctor_id ∈ doctores autorizados
        //       — cita asignada al médico legacy aunque el paciente no esté en pivot
        $builder->where(function ($outer) use (
            $table, $patientColumn, $authorizedUserIds, $allowNullPatient, $userColumn, $creatorColumn,
            $isAppointment, $authorizedDoctorIds, $selfPatientIds
        ) {
            $outer->whereExists(function ($query) use ($table, $patientColumn, $authorizedUserIds) {
                $query->select(DB::raw(1))
                    ->from('doctor_patient')
                    ->whereColumn('doctor_patient.patient_id', "{$table}.{$patientColumn}")
                    ->whereIn('doctor_patient.user_id', $authorizedUserIds)
                    ->where(function ($q) {
                        $q->whereNull('doctor_patient.access_expires_at')
                          ->orWhere('doctor_patient.access_expires_at', '>', now());
                    });
            });

            if ($creatorColumn !== null) {
                $outer->orWhereIn("{$table}.{$creatorColumn}", $authorizedUserIds);
            }

            if ($allowNullPatient && $userColumn !== null) {
                $outer->orWhere(function ($q) use ($table, $patientColumn, $userColumn, $authorizedUserIds) {
                    $q->whereNull("{$table}.{$patientColumn}")
                      ->whereIn("{$table}.{$userColumn}", $authorizedUserIds);
                });
            }

            if ($isAppointment && ! empty($authorizedDoctorIds)) {
                $outer->orWhereIn("{$table}.doctor_id", $authorizedDoctorIds);
            }

            // Self-patient access: registros del propio expediente del user-paciente.
            if (! empty($selfPatientIds)) {
                $outer->orWhereIn("{$table}.{$patientColumn}", $selfPatientIds);
            }
        });
    }

    /**
     * Columna del creador del registro (fallback para casos donde el pivot
     * aún no se ha sincronizado pero el médico es el creador legítimo).
     * Solo aplica para Patient y Consultation; otros modelos no necesitan
     * este escape porque heredan el filtro vía la relación con Patient.
     */
    protected function resolveCreatorColumn(Model $model): ?string
    {
        if ($model instanceof \App\Models\Patient) {
            return 'created_by_user_id';
        }

        if ($model instanceof \App\Models\Consultation) {
            return 'created_by_user_id';
        }

        return null;
    }

    /**
     * ¿El modelo permite registros sin patient_id?
     * En Appointment, las citas pueden ser bloqueos de horario sin paciente.
     */
    protected function allowsNullPatient(Model $model): bool
    {
        return $model instanceof \App\Models\Appointment;
    }

    /**
     * Columna de usuario para el fallback cuando patient_id es NULL.
     */
    protected function resolveUserColumn(Model $model): ?string
    {
        if ($model instanceof \App\Models\Appointment) {
            return 'user_id';
        }

        return null;
    }

    /**
     * Determina la columna del modelo que referencia al paciente.
     * Patient → `id`; otros (Consultation, Appointment, etc.) → `patient_id`.
     */
    protected function resolvePatientColumn(Model $model): string
    {
        if ($model instanceof \App\Models\Patient) {
            return $model->getKeyName();
        }

        return 'patient_id';
    }
}
