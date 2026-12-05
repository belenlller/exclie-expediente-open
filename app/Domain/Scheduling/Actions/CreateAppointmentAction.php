<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\DTOs\AppointmentDTO;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Doctor;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateAppointmentAction
{
    /**
     * @return Appointment (loaded with patient, user, appointmentType)
     */
    public function execute(AppointmentDTO $dto, int $userId): Appointment
    {
        $patientName = $this->resolvePatientName($dto);

        if (! $patientName) {
            throw ValidationException::withMessages([
                'patient_name' => 'Debe seleccionar un paciente válido o capturar el nombre del prospecto.',
            ]);
        }

        $doctorId = Doctor::query()->where('user_id', $userId)->value('id');

        if (! $doctorId) {
            throw ValidationException::withMessages([
                'user_id' => 'No se encontró perfil de doctor para el usuario seleccionado.',
            ]);
        }

        return DB::transaction(function () use ($dto, $userId, $doctorId, $patientName) {
            $attributes = $dto->toArray();
            $attributes['patient_name'] = $patientName;
            $attributes['user_id'] = $userId;
            $attributes['doctor_id'] = $doctorId;
            $attributes['status'] = Appointment::STATUS_SCHEDULED;

            $this->applyTypeDefaults($attributes, $userId);

            $appointment = Appointment::create($attributes);
            $appointment->load(['patient', 'user', 'appointmentType']);

            return $appointment;
        }, attempts: 3);
    }

    private function resolvePatientName(AppointmentDTO $dto): ?string
    {
        $name = trim((string) $dto->get('patient_name', ''));

        if ($name !== '') {
            return $name;
        }

        if ($dto->get('patient_id')) {
            return Patient::find($dto->get('patient_id'))?->full_name;
        }

        return null;
    }

    private function applyTypeDefaults(array &$attributes, int $userId): void
    {
        if (empty($attributes['appointment_type_id'])) {
            return;
        }

        $type = AppointmentType::forUser($userId)->find($attributes['appointment_type_id']);

        if (! $type) {
            return;
        }

        $attributes['color'] ??= $type->color;
        $attributes['title'] ??= $type->name;

        $duration = Carbon::parse($attributes['start'])->diffInMinutes(Carbon::parse($attributes['end']));

        if ($duration < $type->duration) {
            throw ValidationException::withMessages([
                'end' => "La duración mínima para \"{$type->name}\" es de {$type->duration} minutos.",
            ]);
        }
    }
}
