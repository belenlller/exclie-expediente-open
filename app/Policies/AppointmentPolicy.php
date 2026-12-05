<?php

namespace App\Policies;

use App\Models\Appointment;
use App\Models\Doctor;
use App\Models\User;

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

    public function delete(User $user, Appointment $appointment): bool
    {
        return $this->canManage($user, $appointment);
    }

    /**
     * Permite gestionar una cita si el usuario es:
     *  - Creador de la cita (appointment.user_id).
     *  - Médico de la cita (appointment.doctor_id ∈ doctores del usuario).
     *  - Rol amplio (Super Admin / Administrador / Asistente / Recepción /
     *    Enfermería) — heredan visibilidad de organización y administraban
     *    citas en V1.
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

        if ($user->hasAnyRole([
            'Super Admin', 'Administrador',
            'Asistente', 'Recepción', 'Recepcion',
            'Enfermería', 'Enfermeria',
        ])) {
            return true;
        }

        return false;
    }
}
