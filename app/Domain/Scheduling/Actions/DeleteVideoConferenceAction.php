<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\User;

final class DeleteVideoConferenceAction
{
    public function __construct(
        private GoogleCalendarService $calendarService,
        private CreateVideoConferenceAction $videoConferenceAction,
    ) {}

    public function execute(User $user, Appointment|Consultation $entity): void
    {
        $this->videoConferenceAction->authorizeManagement($user, $entity);

        abort_if(empty($entity->google_event_id), 422, 'Esta entidad no tiene una videoconferencia asociada');

        $deleted = $this->calendarService->deleteEvent($user, $entity->google_event_id);
        abort_unless($deleted, 500, 'No se pudo eliminar la videoconferencia');

        $entity->update([
            'is_telemedicine' => false,
            'google_meet_link' => null,
            'google_event_id' => null,
        ]);
    }
}
