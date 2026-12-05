<?php

namespace App\Domain\Scheduling\Actions;

use App\Domain\Scheduling\Services\AppointmentReminderService;
use App\Models\Appointment;
use App\Models\Scopes\DoctorPatientScope;
use App\Notifications\AppointmentReminderNotification;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\LazyCollection;

/**
 * Envía por correo el recordatorio ~24 h antes de cada cita.
 *
 * Reglas (todas verificadas en tests):
 *  - Ventana: citas que empiezan entre +2 h y +26 h. Corre cada hora, así que cada
 *    cita entra a la ventana ~24 h antes (o en la siguiente hora hábil).
 *  - Horario hábil en la zona de la ORGANIZACIÓN: solo de 08:00 a 20:59.
 *  - Solo citas nuevas (sin `legacy_id`), abiertas (agendada/confirmada), con
 *    paciente con correo válido, organización con recordatorios activos y sin
 *    opt-out del paciente.
 *  - Idempotente: se "reclama" la cita con UPDATE ... WHERE reminder_sent_at IS NULL
 *    antes de enviar; dos corridas simultáneas nunca mandan dos correos.
 *  - Citas pasadas/históricas jamás entran (la ventana es siempre futura).
 */
final class SendAppointmentRemindersAction
{
    public const LEAD_MIN_HOURS = 2;

    public const LEAD_MAX_HOURS = 26;

    public const QUIET_BEFORE_HOUR = 8;

    public const QUIET_FROM_HOUR = 21;

    public function __construct(private readonly AppointmentReminderService $reminders) {}

    /**
     * @return array<string, int>
     */
    public function execute(?CarbonInterface $now = null, bool $dryRun = false): array
    {
        $now = Carbon::parse($now ?? now())->utc();
        $counts = [
            'sent' => 0, 'no_email' => 0, 'opted_out' => 0,
            'org_disabled' => 0, 'quiet_hours' => 0, 'candidates' => 0,
        ];

        $this->candidates($now)->each(function (Appointment $appointment) use (&$counts, $now, $dryRun) {
            $counts['candidates']++;
            $skip = $this->skipReason($appointment, $now);
            if ($skip) {
                $counts[$skip]++;

                return;
            }

            if ($dryRun) {
                $counts['sent']++;

                return;
            }

            $claimed = Appointment::query()
                ->withoutGlobalScope(DoctorPatientScope::class)
                ->whereKey($appointment->id)
                ->whereNull('reminder_sent_at')
                ->update(['reminder_sent_at' => $now]);

            if ($claimed !== 1) {
                return;
            }

            try {
                Notification::route('mail', $this->reminders->email($appointment))
                    ->notify(new AppointmentReminderNotification(
                        $appointment->id,
                        $this->reminders->context($appointment),
                    ));
                $counts['sent']++;
            } catch (\Throwable $e) {
                // Liberar para reintentar en la siguiente corrida.
                Appointment::query()
                    ->withoutGlobalScope(DoctorPatientScope::class)
                    ->whereKey($appointment->id)
                    ->update(['reminder_sent_at' => null]);
                Log::error('Recordatorio de cita: fallo al encolar correo', [
                    'appointment_id' => $appointment->id,
                    'error' => $e->getMessage(),
                ]);
            }
        });

        return $counts;
    }

    /** @return LazyCollection<int, Appointment> */
    private function candidates(CarbonInterface $now)
    {
        return Appointment::query()
            ->withoutGlobalScope(DoctorPatientScope::class)
            ->with(['patient.organization', 'doctorProfile.organization', 'doctorProfile.user', 'user'])
            ->whereNull('legacy_id')
            ->whereNull('reminder_sent_at')
            ->whereNotNull('patient_id')
            ->whereIn('status', [Appointment::STATUS_SCHEDULED, Appointment::STATUS_CONFIRMED])
            ->whereBetween('start', [
                $now->copy()->addHours(self::LEAD_MIN_HOURS)->format('Y-m-d H:i:s'),
                $now->copy()->addHours(self::LEAD_MAX_HOURS)->format('Y-m-d H:i:s'),
            ])
            ->lazyById(200);
    }

    private function skipReason(Appointment $appointment, CarbonInterface $now): ?string
    {
        if (! $this->reminders->organizationEnabled($appointment)) {
            return 'org_disabled';
        }
        if ($this->reminders->patientOptedOut($appointment)) {
            return 'opted_out';
        }
        if (! $this->reminders->email($appointment)) {
            return 'no_email';
        }

        $localHour = (int) $now->copy()->timezone($this->reminders->timezoneFor($appointment))->format('G');
        if ($localHour < self::QUIET_BEFORE_HOUR || $localHour >= self::QUIET_FROM_HOUR) {
            return 'quiet_hours';
        }

        return null;
    }
}
