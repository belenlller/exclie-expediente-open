<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Agenda del médico (solo lectura): citas de hoy o de una fecha dada.
 */
class TodayAgendaTool implements Tool
{
    public function __construct(private readonly User $doctor) {}

    public function description(): string
    {
        return 'Consulta la agenda de citas del médico para hoy o una fecha específica: '
            .'horarios, pacientes, estado de cada cita (agendada, confirmada, finalizada, cancelada con motivo, '
            .'no se presentó), si ya se ligó a una consulta, si se cerró automáticamente y si al paciente se le '
            .'envió recordatorio (correo automático ~24 h antes o WhatsApp marcado por recepción). '
            .'Incluye un resumen de faltas (no_show) de los últimos 30 días.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('Fecha Y-m-d (default: hoy)'),
        ];
    }

    public function handle(Request $request): string
    {
        $tz = orgTimezone();
        try {
            $day = Carbon::createFromFormat('Y-m-d', (string) $request['date'], $tz)->startOfDay();
        } catch (\Throwable) {
            $day = orgToday();
        }

        $rows = Appointment::query()
            ->forDoctor($this->doctor->id)
            ->whereBetween('start', [$day->copy()->utc(), $day->copy()->addDay()->utc()])
            ->with('patient:id,first_name,paternal_last_name')
            ->orderBy('start')
            ->get()
            ->map(fn ($a) => array_filter([
                'hora' => $a->start?->timezone($tz)->format('H:i'),
                'paciente' => $a->patient
                    ? trim("{$a->patient->first_name} {$a->patient->paternal_last_name}")
                    : ($a->patient_name ?: 'Prospecto'),
                'estado' => $a->status,
                'estado_texto' => $a->status_label,
                'telemedicina' => $a->is_telemedicine ? true : null,
                'consulta_ligada' => $a->consultation_id ? true : null,
                'motivo_cancelacion' => $a->status === Appointment::STATUS_CANCELED ? $a->cancellation_reason : null,
                'cerrada_automaticamente' => $a->auto_closed_at ? true : null,
                'recordatorio_correo' => $a->reminder_sent_at?->timezone($tz)->format('Y-m-d H:i'),
                'recordatorio_whatsapp' => $a->whatsapp_reminded_at?->timezone($tz)->format('Y-m-d H:i'),
            ], fn ($v) => $v !== null && $v !== ''));

        // Faltas recientes (30 días) para que el Residente pueda comentar asistencia.
        $since = $day->copy()->subDays(30)->utc();
        $noShows = Appointment::query()
            ->forDoctor($this->doctor->id)
            ->where('status', Appointment::STATUS_NO_SHOW)
            ->whereBetween('start', [$since, $day->copy()->utc()])
            ->count();

        return json_encode([
            'fecha' => $day->format('Y-m-d'),
            'citas' => $rows,
            'total' => $rows->count(),
            'faltas_ultimos_30_dias' => $noShows,
            'nota' => 'Las citas sin consulta se cierran solas al día siguiente: finished si hubo consulta o llegada, '
                .'no_show si no. Recepción tiene en Agenda el panel "Recordatorios de mañana" para avisar por WhatsApp.',
        ], JSON_UNESCAPED_UNICODE);
    }
}
