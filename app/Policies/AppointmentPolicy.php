<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AppointmentPolicy
{
    public function view(User $user, Appointment $appointment): bool
    {
        return $this->canManage($user, $appointment);
    }

    public function update(User $user, Appointment $appointment): bool
    {
        return $this->canManage($user, $appointment);
    }

    /**
     * Cambiar el estado o la sala de espera (PATCH …/status). Además de lo que dice canManage, entra quien es
     * recepción por la pivote de su organización (lo que ya admitía AppointmentController::canUpdateAppointmentStatus),
     * siempre que la cita sea de su establecimiento actual. Antes esa ruta no pasaba por la política y respondía 200
     * con el nombre del paciente a quien la política le niega la cita.
     */
    public function updateStatus(User $user, Appointment $appointment): bool
    {
        if ($this->canManage($user, $appointment)) {
            return true;
        }

        $orgRole = strtolower(trim((string) $user->currentOrganization?->users()
            ->where('users.id', $user->id)->first()?->pivot?->role));

        return in_array($orgRole, ['reception', 'recepcion', 'recepción'], true)
            && $this->isInCurrentOrganization($user, $appointment);
    }

    public function delete(User $user, Appointment $appointment): bool
    {
        return $this->canManage($user, $appointment);
    }

    /**
     * Permite gestionar una cita si el usuario es:
     *  - Creador de la cita (appointment.user_id).
     *  - Médico de la cita (appointment.doctor_id ∈ doctores del usuario).
     *  - Super Admin.
     *  - Rol amplio (Administrador / Asistente / Recepción / Enfermería), que
     *    administraban citas en V1, solo si la cita es de su establecimiento
     *    actual. Antes pasaba cualquier cita por id: el
     *    Administrador, al que el scope global no filtra, abría, editaba y
     *    borraba citas de otros establecimientos con el paciente completo.
     *    Dentro del establecimiento no cambia nada: Asistente, Recepción y
     *    Enfermería siguen acotadas además por el scope global.
     *
     * Cubre el caso legacy: cita creada por la recepcionista (user_id de la recepción)
     * pero asignada al médico (doctor_id del médico). El médico tiene que poder
     * borrarla aunque no sea el creador.
     */
    private function canManage(User $user, Appointment $appointment): bool
    {
        if ((int) $user->id === (int) $appointment->user_id) {
            return true;
        }

        if ($appointment->doctor_id
            && Doctor::query()
                ->where('user_id', $user->id)
                ->whereKey($appointment->doctor_id)
                ->exists()) {
            return true;
        }

        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if ($user->hasAnyRole([
            'Administrador',
            'Asistente', 'Recepción', 'Recepcion',
            'Enfermería', 'Enfermeria',
        ])) {
            return $this->isInCurrentOrganization($user, $appointment);
        }

        return false;
    }

    /**
     * ¿La cita es del establecimiento actual del usuario? Appointment no tiene organization_id: manda el del paciente;
     * sin paciente (bloqueo de horario o cita legacy solo con nombre), el del médico asignado; sin ninguno de los dos,
     * que quien la creó pertenezca al establecimiento (lo mismo que muestra la agenda del Administrador).
     */
    private function isInCurrentOrganization(User $user, Appointment $appointment): bool
    {
        $orgId = (int) $user->current_organization_id;
        if ($orgId <= 0 || ! $user->belongsToOrganization($orgId)) {
            return false;
        }

        if ($appointment->patient_id) {
            return (int) DB::table('patients')->where('id', $appointment->patient_id)->value('organization_id') === $orgId;
        }

        if ($appointment->doctor_id) {
            return (int) DB::table('doctors')->where('id', $appointment->doctor_id)->value('organization_id') === $orgId;
        }

        $creator = $appointment->user_id ? User::find($appointment->user_id) : null;

        return $creator !== null && $creator->belongsToOrganization($orgId);
    }
}
