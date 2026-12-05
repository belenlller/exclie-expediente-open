<?php

namespace App\Domain\Clinical\Services;

use App\Domain\Clinical\DTOs\ConsultationDTO;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\DoctorTeamMember;
use App\Models\Patient;
use App\Models\Scopes\DoctorPatientScope;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Establecimiento y visibilidad al crear o editar una consulta (H1 y H13 de la revisión de acceso del 2026-11-28).
 *
 * Antes bastaba con que el paciente y el médico existieran en cualquier establecimiento: una cuenta recién registrada
 * escribía consultas en el expediente de pacientes ajenos. Reglas:
 *  - el paciente es del establecimiento actual del usuario y visible para él (Patient::visibleTo, o creado por un
 *    principal activo de su equipo, como ya lo muestra DoctorPatientScope);
 *  - el médico titular (doctor_id) es de ese establecimiento: su ficha está ahí o su usuario pertenece a él;
 *  - la cita que se liga es de un paciente de ese establecimiento.
 *
 * Se aplica en los FormRequest y otra vez dentro de las Actions, porque el Residente y las herramientas MCP crean
 * consultas sin pasar por el FormRequest.
 */
final class ConsultationAccessGuard
{
    public const PATIENT_REQUIRED = 'Selecciona al paciente de la consulta.';

    public const PATIENT_NOT_VISIBLE = 'El paciente no existe o no tienes acceso a su expediente.';

    public const DOCTOR_OTHER_ORG = 'El médico seleccionado no pertenece a este establecimiento.';

    public const APPOINTMENT_OTHER_ORG = 'La cita seleccionada no pertenece a este establecimiento.';

    public function patientIsVisible(?User $user, int $patientId, ?int $organizationId = null): bool
    {
        $userOrgId = (int) ($user?->current_organization_id ?? 0);

        if (! $user || $patientId <= 0 || $userOrgId <= 0) {
            return false;
        }

        if ($organizationId !== null && $organizationId !== $userOrgId) {
            return false;
        }

        if (Patient::visibleTo($user)->whereKey($patientId)->exists()) {
            return true;
        }

        return $this->createdByActivePrincipal($user, $patientId, $userOrgId);
    }

    /**
     * Paciente creado por un principal activo del usuario (R1 de la revisión del 2026-11-28). DoctorPatientScope ya se
     * lo muestra a la asistente o enfermera del equipo por created_by_user_id aunque no tenga ninguna fila en
     * doctor_patient (paciente «huérfano»), así que abre el formulario; sin esta regla no podía guardar. Es solo esa
     * regla del scope, limitada al establecimiento actual: Patient::visibleTo no se amplía porque rige toda la app.
     * «Activo» lo define DoctorTeamMember::scopeActive (estado active y sin removed_at), igual que el scope.
     */
    private function createdByActivePrincipal(User $user, int $patientId, int $organizationId): bool
    {
        $principalIds = DoctorTeamMember::query()
            ->active()
            ->forMember((int) $user->id)
            ->pluck('principal_user_id');

        if ($principalIds->isEmpty()) {
            return false;
        }

        return Patient::query()
            ->whereKey($patientId)
            ->where('organization_id', $organizationId)
            ->whereIn('created_by_user_id', $principalIds)
            ->exists();
    }

    public function doctorBelongsTo(int $doctorId, int $organizationId): bool
    {
        if ($doctorId <= 0 || $organizationId <= 0) {
            return false;
        }

        $doctor = Doctor::query()->whereKey($doctorId)->first(['id', 'organization_id', 'user_id']);
        if (! $doctor) {
            return false;
        }

        if ((int) $doctor->organization_id === $organizationId) {
            return true;
        }

        // Médico con su ficha en otro establecimiento que también trabaja en este.
        $doctorUser = $doctor->user_id ? User::query()->find($doctor->user_id) : null;

        return $doctorUser !== null && $doctorUser->belongsToOrganization($organizationId);
    }

    public function appointmentBelongsTo(int $appointmentId, int $organizationId): bool
    {
        if ($appointmentId <= 0 || $organizationId <= 0) {
            return false;
        }

        $appointment = Appointment::query()
            ->withoutGlobalScope(DoctorPatientScope::class)
            ->whereKey($appointmentId)
            ->first(['id', 'patient_id']);

        if (! $appointment) {
            return false;
        }

        // Un bloqueo de horario sin paciente nunca se liga (LinkAppointmentToConsultationAction compara paciente).
        if ($appointment->patient_id === null) {
            return true;
        }

        return Patient::query()
            ->withoutGlobalScope(DoctorPatientScope::class)
            ->whereKey($appointment->patient_id)
            ->where('organization_id', $organizationId)
            ->exists();
    }

    /**
     * Segunda barrera de CreateConsultationAction.
     *
     * @throws ValidationException
     */
    public function assertCanCreate(ConsultationDTO $dto): void
    {
        $creator = User::query()->find($dto->createdByUserId);

        if ($dto->patientId <= 0) {
            throw ValidationException::withMessages(['patient_id' => self::PATIENT_REQUIRED]);
        }

        if (! $this->patientIsVisible($creator, $dto->patientId, $dto->organizationId)) {
            throw ValidationException::withMessages(['patient_id' => self::PATIENT_NOT_VISIBLE]);
        }

        if ($dto->doctorId !== null && ! $this->doctorBelongsTo($dto->doctorId, $dto->organizationId)) {
            throw ValidationException::withMessages(['doctor_id' => self::DOCTOR_OTHER_ORG]);
        }

        if ($dto->appointmentId !== null && ! $this->appointmentBelongsTo($dto->appointmentId, $dto->organizationId)) {
            throw ValidationException::withMessages(['appointment_id' => self::APPOINTMENT_OTHER_ORG]);
        }
    }

    /**
     * Segunda barrera de UpdateConsultationAction: el titular no pasa a un médico de otro establecimiento. Si el
     * médico no cambia se deja pasar, para no bloquear la edición de consultas viejas con datos heredados.
     *
     * @throws ValidationException
     */
    public function assertCanUpdate(Consultation $consultation, ConsultationDTO $dto): void
    {
        if ($dto->doctorId === null || (int) $dto->doctorId === (int) $consultation->doctor_id) {
            return;
        }

        if (! $this->doctorBelongsTo($dto->doctorId, (int) $consultation->organization_id)) {
            throw ValidationException::withMessages(['doctor_id' => self::DOCTOR_OTHER_ORG]);
        }
    }
}
