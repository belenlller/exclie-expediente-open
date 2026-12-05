<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\DTOs\AppointmentDTO;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Patient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateAppointmentAction
{
    public function execute(AppointmentDTO $dto, Appointment $appointment): Appointment
    {
        $attributes = $dto->toArray();

        if ($dto->has('patient_name') || $dto->has('patient_id')) {
            $patientName = $this->resolvePatientName(
                $dto->get('patient_id', $appointment->patient_id),
                $dto->get('patient_name', $appointment->patient_name),
            );

            if (! $patientName) {
                throw ValidationException::withMessages([
                    'patient_name' => 'Debe seleccionar un paciente válido o capturar el nombre del prospecto.',
                ]);
            }

            $attributes['patient_name'] = $patientName;
        }

        $this->validateTypeDuration($attributes, $appointment);

        return DB::transaction(function () use ($appointment, $attributes) {
            $appointment->update($attributes);
            $appointment->load(['patient', 'user', 'appointmentType']);

            return $appointment;
        }, attempts: 3);
    }

    private function resolvePatientName(?int $patientId, ?string $patientName): ?string
    {
        $name = trim((string) ($patientName ?? ''));

        if ($name !== '') {
            return $name;
        }

        if ($patientId) {
            return Patient::find($patientId)?->full_name;
        }

        return null;
    }

    private function validateTypeDuration(array $attributes, Appointment $appointment): void
    {
        $typeId = $attributes['appointment_type_id'] ?? $appointment->appointment_type_id;

        if (! $typeId) {
            return;
        }

        $type = AppointmentType::forUser($appointment->user_id)->find($typeId);

        if (! $type) {
            return;
        }

        $start = $attributes['start'] ?? $appointment->start;
        $end = $attributes['end'] ?? $appointment->end;
        $duration = Carbon::parse($start)->diffInMinutes(Carbon::parse($end));

        if ($duration < $type->duration) {
            throw ValidationException::withMessages([
                'end' => "La duración mínima para \"{$type->name}\" es de {$type->duration} minutos.",
            ]);
        }
    }
}
