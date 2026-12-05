<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

final class CreateVideoConferenceAction
{
    public function __construct(
        private GoogleCalendarService $calendarService,
    ) {}

    /**
     * Crea una videoconferencia Google Meet para una cita o consulta.
     *
     * @return array{meet_link: string, event_id: string, html_link: ?string, start_time: ?string, end_time: ?string}
     */
    public function execute(User $user, Appointment|Consultation $entity): array
    {
        $this->authorizeManagement($user, $entity);
        if ($entity->patient_id) {
            \App\Domain\Privacy\Services\PatientConsentGate::ensure((int) $entity->patient_id, 'telemedicine');
        }

        abort_unless(
            $this->calendarService->isConnected($user),
            422,
            'Debes conectar tu cuenta de Google primero'
        );

        $result = $entity instanceof Appointment
            ? $this->calendarService->createVideoConferenceForAppointment($entity)
            : $this->calendarService->createVideoConferenceForConsultation($entity);

        abort_unless($result, 500, 'No se pudo crear la videoconferencia');

        $entityType = $entity instanceof Appointment ? 'cita' : 'consulta';
        Log::info("Videoconferencia creada para {$entityType}", [
            "{$entityType}_id" => $entity->id,
            'event_id' => $result['event_id'],
            'user_id' => $user->id,
        ]);

        return [
            'meet_link' => $result['meet_link'],
            'event_id' => $result['event_id'],
            'html_link' => $result['html_link'] ?? null,
            'start_time' => $result['start_time'] ?? null,
            'end_time' => $result['end_time'] ?? null,
        ];
    }

    public function authorizeManagement(User $user, Appointment|Consultation $entity): void
    {
        if ($user->hasRole('admin')) {
            return;
        }

        $doctor = $entity->doctor ?? null;
        abort_unless($doctor && $doctor->user_id === $user->id, 403, 'No tienes permiso para gestionar esta entidad');
    }
}
