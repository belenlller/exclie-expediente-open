<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Scheduling\Actions\BuildReminderPanelAction;
use App\Domain\Scheduling\Services\AppointmentReminderService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Scheduling\UpdateReminderOptOutRequest;
use App\Http\Requests\Scheduling\UpdateReminderSettingsRequest;
use App\Models\Appointment;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recordatorios de cita para recepción (panel "Recordatorios de mañana").
 * El envío automático por correo lo hace el comando programado; aquí está el canal
 * asistido por WhatsApp (wa.me) y los interruptores de opt-out.
 */
class AppointmentReminderController extends Controller
{
    use AuthorizesRequests;

    public function index(Request $request, BuildReminderPanelAction $action): JsonResponse
    {
        $request->validate(['date' => 'nullable|date_format:Y-m-d']);

        return response()->json($action->execute($request->user(), $request->query('date')));
    }

    public function markWhatsapp(Request $request, Appointment $appointment, AppointmentReminderService $reminders): JsonResponse
    {
        $this->authorize('update', $appointment);

        $appointment->update(['whatsapp_reminded_at' => now(), 'whatsapp_reminded_by' => $request->user()->id]);

        return response()->json(['row' => $reminders->panelRow($appointment->fresh())]);
    }

    public function updateOptOut(UpdateReminderOptOutRequest $request, Appointment $appointment, AppointmentReminderService $reminders): JsonResponse
    {
        $appointment->patient()->first()?->update(['appointment_reminders_opt_out' => $request->boolean('opt_out')]);

        return response()->json(['row' => $reminders->panelRow($appointment->fresh())]);
    }

    public function updateSettings(UpdateReminderSettingsRequest $request): JsonResponse
    {
        $request->user()->currentOrganization->update(['appointment_reminders_enabled' => $request->boolean('enabled')]);

        return response()->json(['org_reminders_enabled' => $request->boolean('enabled')]);
    }
}
