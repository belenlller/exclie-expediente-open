<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Support\Facades\Log;

final class CreateInstantTeleconsultationAction
{
    public function __construct(
        private GoogleCalendarService $calendarService,
    ) {}

    /**
     * @return array{appointment: Appointment, meet_link: string, event_id: string, html_link: ?string, start_time: string, end_time: string}
     */
    public function execute(User $user, Patient $patient): array
    {
        abort_unless(
            $user->hasRole(['Médico', 'Medico', 'admin', 'Administrador', 'Super Admin']),
            403,
            'No tienes permiso para crear teleconsultas'
        );

        abort_unless(
            $this->calendarService->isConnected($user),
            422,
            'Debes conectar tu cuenta de Google Calendar primero. Ve a Configuración > Integraciones.'
        );

        $doctor = $user->doctor;
        abort_unless($doctor, 422, 'No tienes un perfil de médico configurado');

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'doctor_id' => $doctor->id,
            'title' => 'Teleconsulta - '.$patient->first_name.' '.$patient->paternal_last_name,
            'start' => now(),
            'end' => now()->addMinutes(30),
            'status' => 'confirmed',
            'is_telemedicine' => true,
            'telemedicine_status' => 'scheduled',
            'notes' => 'Teleconsulta iniciada desde el listado de pacientes',
        ]);

        $result = $this->calendarService->createVideoConferenceForAppointment($appointment);

        if (! $result || empty($result['meet_link'])) {
            $appointment->delete();
            abort(500, 'No se pudo crear la videoconferencia. Verifica tu conexión con Google.');
        }

        $appointment->update([
            'google_meet_link' => $result['meet_link'],
            'google_event_id' => $result['event_id'],
            'telemedicine_status' => 'ready',
        ]);

        Log::info('Teleconsulta instantánea creada', [
            'patient_id' => $patient->id,
            'appointment_id' => $appointment->id,
            'meet_link' => $result['meet_link'],
            'user_id' => $user->id,
        ]);

        return [
            'appointment' => $appointment,
            'meet_link' => $result['meet_link'],
            'event_id' => $result['event_id'],
            'html_link' => $result['html_link'] ?? null,
            'start_time' => $result['start_time'] ?? now()->toIso8601String(),
            'end_time' => $result['end_time'] ?? now()->addMinutes(30)->toIso8601String(),
        ];
    }
}
