<?php

namespace App\Http\Controllers\Api;

use App\Domain\Scheduling\Actions\CreateInstantTeleconsultationAction;
use App\Domain\Scheduling\Actions\CreateVideoConferenceAction;
use App\Domain\Scheduling\Actions\DeleteVideoConferenceAction;
use App\Domain\Scheduling\Services\GoogleCalendarService;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class TelemedicineController extends Controller
{
    public function __construct(
        private GoogleCalendarService $calendarService,
    ) {}

    public function checkConnection(): JsonResponse
    {
        $isConnected = $this->calendarService->isConnected(Auth::user());

        return response()->json([
            'connected' => $isConnected,
            'message' => $isConnected
                ? 'Cuenta de Google Calendar conectada'
                : 'No hay conexión con Google Calendar',
        ]);
    }

    public function createMeetForAppointment(Request $request, Appointment $appointment, CreateVideoConferenceAction $action): JsonResponse
    {
        $result = $action->execute($request->user(), $appointment);

        return response()->json(['success' => true, 'message' => 'Videoconferencia creada exitosamente', 'data' => $result]);
    }

    public function createMeetForConsultation(Request $request, Consultation $consultation, CreateVideoConferenceAction $action): JsonResponse
    {
        $result = $action->execute($request->user(), $consultation);

        return response()->json(['success' => true, 'message' => 'Videoconferencia creada exitosamente', 'data' => $result]);
    }

    public function deleteMeetForAppointment(Appointment $appointment, DeleteVideoConferenceAction $action): JsonResponse
    {
        $action->execute(Auth::user(), $appointment);

        return response()->json(['success' => true, 'message' => 'Videoconferencia eliminada exitosamente']);
    }

    public function deleteMeetForConsultation(Consultation $consultation, DeleteVideoConferenceAction $action): JsonResponse
    {
        $action->execute(Auth::user(), $consultation);

        return response()->json(['success' => true, 'message' => 'Videoconferencia eliminada exitosamente']);
    }

    public function createInstantTeleconsultation(Request $request, Patient $patient, CreateInstantTeleconsultationAction $action): JsonResponse
    {
        $result = $action->execute($request->user(), $patient);

        return response()->json([
            'success' => true,
            'message' => 'Teleconsulta creada exitosamente',
            'meet_link' => $result['meet_link'],
            'appointment_id' => $result['appointment']->id,
            'data' => [
                'meet_link' => $result['meet_link'],
                'event_id' => $result['event_id'],
                'html_link' => $result['html_link'],
                'start_time' => $result['start_time'],
                'end_time' => $result['end_time'],
            ],
        ]);
    }
}
