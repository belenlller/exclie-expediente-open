<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class ScheduleTelemedicineAction
{
    /**
     * @return array{appointment: Appointment, meet_link: ?string}
     */
    public function execute(Patient $patient, User $doctor, string $date, string $time, ?string $notes = null): array
    {
        \App\Domain\Privacy\Services\PatientConsentGate::ensure($patient, 'telemedicine', 'date');

        $startDateTime = Carbon::parse($date.' '.$time);
        $endDateTime = (clone $startDateTime)->addMinutes(30);

        $appointment = DB::transaction(function () use ($patient, $doctor, $startDateTime, $endDateTime, $notes) {
            $appointmentType = AppointmentType::firstOrCreate(
                ['name' => 'Teleconsulta'],
                [
                    'color' => '#8b5cf6',
                    'duration_minutes' => 30,
                    'user_id' => $doctor->id,
                ]
            );

            return Appointment::create([
                'user_id' => $doctor->id,
                'patient_id' => $patient->id,
                'appointment_type_id' => $appointmentType->id,
                'patient_name' => $patient->full_name,
                'title' => 'Teleconsulta',
                'start' => $startDateTime,
                'end' => $endDateTime,
                'status' => 'scheduled',
                'notes' => $notes,
                'phone' => $patient->mobile_phone ?? $patient->phone,
                'is_telemedicine' => true,
            ]);
        }, attempts: 3);

        return [
            'appointment' => $appointment,
            'meet_link' => $this->createGoogleMeetLink($appointment),
        ];
    }

    private function createGoogleMeetLink(Appointment $appointment): ?string
    {
        try {
            $service = app(GoogleCalendarService::class);
            $result = $service->createVideoConferenceForAppointment($appointment);

            return $result['meet_link'] ?? null;
        } catch (\Throwable $e) {
            Log::warning('No se pudo crear evento de Google Calendar para teleconsulta: '.$e->getMessage());

            return null;
        }
    }
}
