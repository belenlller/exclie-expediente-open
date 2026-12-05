<?php

namespace App\Mcp\Tools\Emr;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Appointment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-today-agenda')]
#[Title('Agenda del Día')]
#[Description('Obtiene todas las citas de hoy (zona de la organización) para el doctor autenticado, ordenadas por hora: estado, consulta ligada, motivo de cancelación, cierre automático y recordatorios enviados (correo/WhatsApp).')]
#[IsReadOnly]
class GetTodayAgendaTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);

        try {
            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            // Día de la organización (APP_TIMEZONE=UTC).
            [$today, $endOfDay] = orgTodayRangeUtc();
            $tz = orgTimezone();

            $appointments = Appointment::with(['patient', 'appointmentType'])
                ->forDoctor($user->id)
                ->dateRange($today, $endOfDay)
                ->orderBy('start')
                ->get()
                ->map(fn (Appointment $a) => [
                    'id' => $a->id,
                    'start' => $a->start?->timezone($tz)->format('H:i'),
                    'end' => $a->end?->timezone($tz)->format('H:i'),
                    'status' => $a->status,
                    'status_label' => $a->status_label,
                    'title' => $a->title,
                    'patient_name' => $a->patient_display_name,
                    'patient_id' => $a->patient_id,
                    'appointment_type' => $a->appointmentType?->name,
                    'is_telemedicine' => (bool) $a->is_telemedicine,
                    'is_in_office' => (bool) $a->is_in_office,
                    'notes' => $a->notes,
                    'phone' => $a->phone,
                    'google_meet_link' => $a->google_meet_link,
                    'consultation_id' => $a->consultation_id,
                    'cancellation_reason' => $a->status === Appointment::STATUS_CANCELED ? $a->cancellation_reason : null,
                    'auto_closed' => $a->auto_closed_at !== null,
                    'reminder_email_sent_at' => $a->reminder_sent_at?->timezone($tz)->toIso8601String(),
                    'reminder_whatsapp_at' => $a->whatsapp_reminded_at?->timezone($tz)->toIso8601String(),
                ]);

            // Summary counts
            $statusCounts = $appointments->groupBy('status')->map->count();

            $this->audit($request, 'emr', 'get-today-agenda', [], true, null, $this->elapsed($startTime));

            return Response::json([
                'date' => $today->copy()->timezone($tz)->format('Y-m-d'),
                'doctor_id' => $user->id,
                'total' => $appointments->count(),
                'status_summary' => $statusCounts->all(),
                'appointments' => $appointments->values()->all(),
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'get-today-agenda', [], $e, $this->elapsed($startTime), "Error obteniendo agenda");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
