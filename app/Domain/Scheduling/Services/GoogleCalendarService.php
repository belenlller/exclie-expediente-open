<?php

namespace App\Domain\Scheduling\Services;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Google\Client as GoogleClient;
use Google\Service\Calendar;
use Google\Service\Calendar\ConferenceData;
use Google\Service\Calendar\ConferenceSolutionKey;
use Google\Service\Calendar\CreateConferenceRequest;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\EventDateTime;
use Google\Service\Calendar\EventReminder;
use Google\Service\Calendar\EventReminders;
use Illuminate\Support\Facades\Log;

class GoogleCalendarService
{
    protected ?GoogleClient $client = null;

    protected ?Calendar $calendarService = null;

    /**
     * Inicializar el servicio con el token del usuario
     */
    public function initializeForUser(User $user): bool
    {
        if (empty($user->google_token)) {
            Log::warning('Usuario no tiene token de Google', ['user_id' => $user->id]);

            return false;
        }

        try {
            $this->client = new GoogleClient;
            $this->client->setClientId(config('services.google.client_id'));
            $this->client->setClientSecret(config('services.google.client_secret'));
            $this->client->setAccessToken($user->google_token);

            // Si el token expiró, intentar refrescarlo
            if ($this->client->isAccessTokenExpired()) {
                if (empty($user->google_refresh_token)) {
                    Log::warning('Token expirado y no hay refresh token', ['user_id' => $user->id]);

                    return false;
                }

                $this->client->fetchAccessTokenWithRefreshToken($user->google_refresh_token);
                $newToken = $this->client->getAccessToken();

                // Actualizar el token en la base de datos
                // forceFill: google_token no es mass-assignable (H-013).
                $user->forceFill(['google_token' => json_encode($newToken)])->save();

                Log::info('Token de Google refrescado automáticamente', ['user_id' => $user->id]);
            }

            $this->calendarService = new Calendar($this->client);

            return true;
        } catch (Exception $e) {
            Log::error('Error al inicializar Google Calendar Service', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Crear una videoconferencia (Google Meet) para una cita
     */
    public function createVideoConference(
        User $doctor,
        Patient $patient,
        Carbon $startTime,
        int $durationMinutes = 30,
        ?string $description = null
    ): ?array {
        if (! $this->initializeForUser($doctor)) {
            throw new Exception('No se pudo inicializar el servicio de Google Calendar para el doctor');
        }

        try {
            $endTime = $startTime->copy()->addMinutes($durationMinutes);

            // Crear el evento
            $event = new Event;
            $event->setSummary("Consulta Exclie: Dr. {$doctor->name} - P. {$patient->full_name}");
            $event->setDescription($description ?? "Consulta médica virtual con {$doctor->name}");

            // Configurar horario de inicio
            $start = new EventDateTime;
            $start->setDateTime($startTime->toRfc3339String());
            $start->setTimeZone($startTime->getTimezone()->getName());
            $event->setStart($start);

            // Configurar horario de fin
            $end = new EventDateTime;
            $end->setDateTime($endTime->toRfc3339String());
            $end->setTimeZone($endTime->getTimezone()->getName());
            $event->setEnd($end);

            // Agregar asistentes
            $attendees = [];

            // Email del doctor (organizador)
            if ($doctor->email) {
                $attendees[] = ['email' => $doctor->email, 'responseStatus' => 'accepted'];
            }

            // Email del paciente
            if ($patient->email) {
                $attendees[] = ['email' => $patient->email];
            }

            if (! empty($attendees)) {
                $event->setAttendees($attendees);
            }

            // Configurar recordatorios
            $reminders = new EventReminders;
            $reminders->setUseDefault(false);

            $reminderList = [];

            $reminder1 = new EventReminder;
            $reminder1->setMethod('email');
            $reminder1->setMinutes(60 * 24); // 1 día antes
            $reminderList[] = $reminder1;

            $reminder2 = new EventReminder;
            $reminder2->setMethod('popup');
            $reminder2->setMinutes(15); // 15 minutos antes
            $reminderList[] = $reminder2;

            $reminders->setOverrides($reminderList);
            $event->setReminders($reminders);

            // Crear la conferencia de Google Meet
            $conferenceData = new ConferenceData;
            $createRequest = new CreateConferenceRequest;
            $createRequest->setRequestId('exclie_'.time().'_'.uniqid());

            $solutionKey = new ConferenceSolutionKey;
            $solutionKey->setType('hangoutsMeet');
            $createRequest->setConferenceSolutionKey($solutionKey);

            $conferenceData->setCreateRequest($createRequest);
            $event->setConferenceData($conferenceData);

            // Insertar el evento con conferenceDataVersion = 1
            $calendarId = 'primary';
            $optParams = ['conferenceDataVersion' => 1];

            $createdEvent = $this->calendarService->events->insert($calendarId, $event, $optParams);

            Log::info('Evento de Google Calendar creado con Meet', [
                'event_id' => $createdEvent->getId(),
                'meet_link' => $createdEvent->getConferenceData()?->getEntryPoints()[0]?->getUri(),
                'doctor_id' => $doctor->id,
                'patient_id' => $patient->id,
            ]);

            // Extraer el link de Meet
            $meetLink = null;
            $conferenceData = $createdEvent->getConferenceData();
            if ($conferenceData) {
                $entryPoints = $conferenceData->getEntryPoints();
                if (! empty($entryPoints)) {
                    $meetLink = $entryPoints[0]->getUri();
                }
            }

            return [
                'event_id' => $createdEvent->getId(),
                'meet_link' => $meetLink,
                'html_link' => $createdEvent->getHtmlLink(),
                'start_time' => $startTime->toDateTimeString(),
                'end_time' => $endTime->toDateTimeString(),
            ];

        } catch (Exception $e) {
            Log::error('Error al crear videoconferencia en Google Calendar', [
                'doctor_id' => $doctor->id,
                'patient_id' => $patient->id,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * Crear una videoconferencia para una consulta existente
     */
    public function createVideoConferenceForConsultation(Consultation $consultation): ?array
    {
        $doctor = $consultation->doctor?->user;
        $patient = $consultation->patient;

        if (! $doctor) {
            throw new Exception('La consulta no tiene un doctor asociado');
        }

        if (! $patient) {
            throw new Exception('La consulta no tiene un paciente asociado');
        }

        // Usar la fecha de la consulta o la fecha actual + 1 hora
        $startTime = $consultation->scheduled_at
            ? Carbon::parse($consultation->scheduled_at)
            : Carbon::now()->addHour();

        $result = $this->createVideoConference(
            $doctor,
            $patient,
            $startTime,
            30, // duración por defecto
            $consultation->reason ?? 'Consulta médica virtual'
        );

        if ($result) {
            // Actualizar la consulta con los datos de Meet
            $consultation->update([
                'is_telemedicine' => true,
                'google_meet_link' => $result['meet_link'],
                'google_event_id' => $result['event_id'],
            ]);
        }

        return $result;
    }

    /**
     * Crear una videoconferencia para una cita (appointment)
     */
    public function createVideoConferenceForAppointment(Appointment $appointment): ?array
    {
        // doctor() es un alias de user() y retorna directamente el User
        $doctor = $appointment->doctor;
        $patient = $appointment->patient;

        if (! $doctor) {
            throw new Exception('La cita no tiene un doctor asociado');
        }

        if (! $patient) {
            throw new Exception('La cita no tiene un paciente asociado');
        }

        // El modelo usa 'start' y 'end', no 'scheduled_at'
        $startTime = Carbon::parse($appointment->start);
        $endTime = Carbon::parse($appointment->end);
        $duration = $startTime->diffInMinutes($endTime) ?: 30;

        $result = $this->createVideoConference(
            $doctor,
            $patient,
            $startTime,
            $duration,
            $appointment->notes ?? 'Cita médica virtual'
        );

        if ($result) {
            // Actualizar la cita con los datos de Meet
            $appointment->update([
                'is_telemedicine' => true,
                'google_meet_link' => $result['meet_link'],
                'google_event_id' => $result['event_id'],
            ]);
        }

        return $result;
    }

    /**
     * Eliminar un evento de Google Calendar
     */
    public function deleteEvent(User $user, string $eventId): bool
    {
        if (! $this->initializeForUser($user)) {
            return false;
        }

        try {
            $this->calendarService->events->delete('primary', $eventId);

            Log::info('Evento de Google Calendar eliminado', [
                'event_id' => $eventId,
                'user_id' => $user->id,
            ]);

            return true;
        } catch (Exception $e) {
            Log::error('Error al eliminar evento de Google Calendar', [
                'event_id' => $eventId,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Actualizar un evento existente
     */
    public function updateEvent(
        User $user,
        string $eventId,
        array $updates
    ): ?array {
        if (! $this->initializeForUser($user)) {
            return null;
        }

        try {
            $event = $this->calendarService->events->get('primary', $eventId);

            if (isset($updates['summary'])) {
                $event->setSummary($updates['summary']);
            }

            if (isset($updates['description'])) {
                $event->setDescription($updates['description']);
            }

            if (isset($updates['start_time'])) {
                $start = new EventDateTime;
                $start->setDateTime(Carbon::parse($updates['start_time'])->toRfc3339String());
                $event->setStart($start);
            }

            if (isset($updates['end_time'])) {
                $end = new EventDateTime;
                $end->setDateTime(Carbon::parse($updates['end_time'])->toRfc3339String());
                $event->setEnd($end);
            }

            $updatedEvent = $this->calendarService->events->update('primary', $eventId, $event);

            Log::info('Evento de Google Calendar actualizado', [
                'event_id' => $eventId,
                'user_id' => $user->id,
            ]);

            return [
                'event_id' => $updatedEvent->getId(),
                'html_link' => $updatedEvent->getHtmlLink(),
            ];

        } catch (Exception $e) {
            Log::error('Error al actualizar evento de Google Calendar', [
                'event_id' => $eventId,
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Obtener los próximos eventos del calendario del usuario
     */
    public function getUpcomingEvents(User $user, int $maxResults = 10): array
    {
        if (! $this->initializeForUser($user)) {
            return [];
        }

        try {
            $optParams = [
                'maxResults' => $maxResults,
                'orderBy' => 'startTime',
                'singleEvents' => true,
                'timeMin' => Carbon::now()->toRfc3339String(),
            ];

            $results = $this->calendarService->events->listEvents('primary', $optParams);
            $events = [];

            foreach ($results->getItems() as $event) {
                $events[] = [
                    'id' => $event->getId(),
                    'summary' => $event->getSummary(),
                    'description' => $event->getDescription(),
                    'start' => $event->getStart()->getDateTime() ?? $event->getStart()->getDate(),
                    'end' => $event->getEnd()->getDateTime() ?? $event->getEnd()->getDate(),
                    'meet_link' => $event->getConferenceData()?->getEntryPoints()[0]?->getUri(),
                    'html_link' => $event->getHtmlLink(),
                ];
            }

            return $events;

        } catch (Exception $e) {
            Log::error('Error al obtener eventos de Google Calendar', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Verificar si el usuario tiene una conexión válida con Google Calendar
     */
    public function isConnected(User $user): bool
    {
        return $this->initializeForUser($user);
    }
}
