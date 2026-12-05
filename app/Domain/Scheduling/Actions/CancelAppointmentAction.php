<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\DTOs\CancelAppointmentDTO;
use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Models\Appointment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Cancela una cita con motivo (antes la única salida era BORRARLA: 0 canceladas en
 * toda la historia de PROD). Conserva la cita para trazabilidad y, si tenía evento en
 * Google Calendar/Meet, lo elimina del calendario del médico (best effort: si Google
 * falla, la cita queda cancelada igual y se registra en el log).
 */
final class CancelAppointmentAction
{
    public function __construct(private readonly GoogleCalendarService $calendar) {}

    /** @return array{appointment: Appointment, calendar_synced: bool|null} */
    public function execute(Appointment $appointment, CancelAppointmentDTO $dto): array
    {
        if ($appointment->consultation_id
            || in_array($appointment->status, [Appointment::STATUS_FINISHED, Appointment::STATUS_COMPLETED_LEGACY], true)) {
            throw ValidationException::withMessages([
                'reason' => 'La cita ya fue atendida; no se puede cancelar.',
            ]);
        }

        DB::transaction(function () use ($appointment, $dto) {
            $appointment->update([
                'status' => Appointment::STATUS_CANCELED,
                'cancellation_reason' => $dto->reason,
                'canceled_at' => now(),
                'canceled_by_user_id' => $dto->canceledByUserId,
                'is_in_office' => false,
            ]);
        }, attempts: 3);

        $calendarSynced = null;
        if ($appointment->google_event_id) {
            $calendarSynced = $this->removeFromGoogleCalendar($appointment);
        }

        $appointment->load(['patient', 'user', 'appointmentType']);

        return ['appointment' => $appointment, 'calendar_synced' => $calendarSynced];
    }

    private function removeFromGoogleCalendar(Appointment $appointment): bool
    {
        $owner = $appointment->user;
        if (! $owner) {
            return false;
        }

        try {
            $deleted = $this->calendar->deleteEvent($owner, $appointment->google_event_id);
        } catch (\Throwable $e) {
            Log::warning('Cancelación de cita: no se pudo borrar el evento de Google Calendar', [
                'appointment_id' => $appointment->id,
                'error' => $e->getMessage(),
            ]);
            $deleted = false;
        }

        if ($deleted) {
            $appointment->update(['google_event_id' => null, 'google_meet_link' => null]);
        }

        return $deleted;
    }
}
