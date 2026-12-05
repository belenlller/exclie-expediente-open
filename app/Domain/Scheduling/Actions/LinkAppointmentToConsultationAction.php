<?php

namespace App\Domain\Scheduling\Actions;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Scopes\DoctorPatientScope;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Liga cita ↔ consulta (`appointments.consultation_id`) y marca la cita como atendida.
 *
 * Revisión de datos 2026-10-02: casi ninguna cita de los últimos 12 meses estaba ligada,
 * porque la liga dependía de entrar por "Iniciar consulta" desde la agenda. Ahora:
 *  1. Si la consulta trae `appointment_id` explícito → se usa ese (validando paciente).
 *  2. Si no → se busca la cita del MISMO DÍA (zona de la organización), MISMO paciente
 *     y MISMO médico que siga sin consulta ligada y no esté cancelada.
 *
 * Nunca envía mensajes ni toca Google Calendar.
 */
final class LinkAppointmentToConsultationAction
{
    private const NOT_LINKABLE = [
        Appointment::STATUS_CANCELED,
        Appointment::STATUS_NO_SHOW,
    ];

    public function execute(Consultation $consultation, ?int $appointmentId = null): ?Appointment
    {
        $appointment = $appointmentId
            ? $this->explicitAppointment($consultation, $appointmentId)
            : $this->sameDayAppointment($consultation);

        if (! $appointment) {
            return null;
        }

        $attributes = ['consultation_id' => $consultation->id];
        if (in_array($appointment->status, Appointment::OPEN_STATUSES, true)) {
            $attributes['status'] = Appointment::STATUS_FINISHED;
            $attributes['color'] = '#6c757d';
        }

        $appointment->update($attributes);

        return $appointment;
    }

    /**
     * Inverso, para el cierre automático: la consulta del mismo día/paciente/médico
     * de una cita que quedó sin ligar. Null si no hay.
     */
    public function findConsultationFor(Appointment $appointment): ?Consultation
    {
        if (! $appointment->patient_id || ! $appointment->start) {
            return null;
        }

        [$from, $to] = $this->localDayRangeUtc($appointment->start, $this->timezoneForAppointment($appointment));
        $doctorIds = $this->doctorIdsForAppointment($appointment);

        return Consultation::query()
            ->withoutGlobalScope(DoctorPatientScope::class)
            ->where('patient_id', $appointment->patient_id)
            ->whereBetween('consulted_at', [$from, $to])
            ->where(function ($q) use ($appointment, $doctorIds) {
                $q->where('created_by_user_id', $appointment->user_id);
                if ($doctorIds !== []) {
                    $q->orWhereIn('doctor_id', $doctorIds);
                }
            })
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('appointments as a2')
                    ->whereColumn('a2.consultation_id', 'consultations.id')
                    ->whereNull('a2.deleted_at');
            })
            ->orderBy('consulted_at')
            ->first();
    }

    private function explicitAppointment(Consultation $consultation, int $appointmentId): ?Appointment
    {
        $appointment = Appointment::query()
            ->withoutGlobalScope(DoctorPatientScope::class)
            ->find($appointmentId);

        if (! $appointment) {
            Log::warning('Appointment not found', ['appointment_id' => $appointmentId]);

            return null;
        }

        if ((int) $appointment->patient_id !== (int) $consultation->patient_id) {
            Log::warning('Appointment patient mismatch', [
                'appointment_id' => $appointmentId,
                'appointment_patient_id' => $appointment->patient_id,
                'consultation_patient_id' => $consultation->patient_id,
            ]);

            return null;
        }

        return $appointment;
    }

    private function sameDayAppointment(Consultation $consultation): ?Appointment
    {
        $userIds = array_values(array_filter([
            (int) $consultation->created_by_user_id,
            (int) ($consultation->doctor_id
                ? Doctor::query()->whereKey($consultation->doctor_id)->value('user_id')
                : 0),
        ]));
        $doctorIds = array_values(array_filter([(int) $consultation->doctor_id]));

        if (! $consultation->patient_id || ($userIds === [] && $doctorIds === [])) {
            return null;
        }

        $when = Carbon::parse($consultation->consulted_at ?? $consultation->created_at ?? now());
        $tz = $consultation->organization?->timezone ?: 'America/Chihuahua';
        [$from, $to] = $this->localDayRangeUtc($when, $tz);

        /** @var Collection<int, Appointment> $candidates */
        $candidates = Appointment::query()
            ->withoutGlobalScope(DoctorPatientScope::class)
            ->where('patient_id', $consultation->patient_id)
            ->whereNull('consultation_id')
            ->whereNotIn('status', self::NOT_LINKABLE)
            ->whereBetween('start', [$from, $to])
            ->where(function ($q) use ($userIds, $doctorIds) {
                if ($userIds !== []) {
                    $q->whereIn('user_id', $userIds);
                }
                if ($doctorIds !== []) {
                    $q->orWhereIn('doctor_id', $doctorIds);
                }
            })
            ->get();

        // La más cercana a la hora de la consulta.
        return $candidates
            ->sortBy(fn (Appointment $a) => abs($a->start->diffInSeconds($when, false)))
            ->first();
    }

    /** @return array{0: string, 1: string} */
    private function localDayRangeUtc(Carbon $moment, string $tz): array
    {
        $local = $moment->copy()->timezone($tz);

        return [
            $local->copy()->startOfDay()->utc()->format('Y-m-d H:i:s'),
            $local->copy()->endOfDay()->utc()->format('Y-m-d H:i:s'),
        ];
    }

    private function timezoneForAppointment(Appointment $appointment): string
    {
        return $appointment->doctorProfile?->organization?->timezone
            ?: $appointment->patient?->organization?->timezone
            ?: 'America/Chihuahua';
    }

    /** @return list<int> */
    private function doctorIdsForAppointment(Appointment $appointment): array
    {
        $ids = [(int) $appointment->doctor_id];
        $ids = array_merge($ids, Doctor::query()->where('user_id', $appointment->user_id)->pluck('id')->map(fn ($id) => (int) $id)->all());

        return array_values(array_unique(array_filter($ids)));
    }
}
