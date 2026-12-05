<?php

namespace App\Domain\Scheduling\Actions;

use App\Models\Appointment;
use App\Models\Scopes\DoctorPatientScope;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Cierre automático de citas que quedaron "abiertas" más de 1 día después de su hora.
 *
 *  - Con consulta ligada (o una consulta del mismo día/paciente/médico, que se liga aquí) → finished
 *  - El paciente llegó (sala de espera / en consulta) pero no hay consulta → finished
 *  - Sin rastro de atención → no_show
 *
 * ⚠️ Solo cambia estado: NO envía correos, recordatorios ni toca Google Calendar.
 * ⚠️ Por default excluye citas importadas de v1 (`legacy_id`): esas agendas siguen
 *    viviendo en el sistema legacy y su estado aquí no es confiable.
 */
final class CloseStaleAppointmentsAction
{
    public function __construct(
        private readonly LinkAppointmentToConsultationAction $linker,
    ) {}

    /**
     * @return array{finished_linked: int, finished_arrived: int, no_show: int, total: int}
     */
    public function execute(CarbonInterface $now, bool $includeLegacy = false, bool $dryRun = false): array
    {
        $counts = ['finished_linked' => 0, 'finished_arrived' => 0, 'no_show' => 0, 'total' => 0];
        $cutoff = $now->copy()->utc()->subDay()->format('Y-m-d H:i:s');

        Appointment::query()
            ->withoutGlobalScope(DoctorPatientScope::class)
            ->with(['doctorProfile.organization', 'patient.organization'])
            ->whereIn('status', Appointment::OPEN_STATUSES)
            ->where('start', '<', $cutoff)
            ->when(! $includeLegacy, fn ($q) => $q->whereNull('legacy_id'))
            ->chunkById(500, function ($appointments) use (&$counts, $now, $dryRun) {
                foreach ($appointments as $appointment) {
                    [$status, $bucket, $consultationId] = $this->resolve($appointment);
                    $counts[$bucket]++;
                    $counts['total']++;

                    if ($dryRun) {
                        continue;
                    }

                    $attributes = [
                        'status' => $status,
                        'auto_closed_at' => $now->copy()->utc(),
                        'updated_at' => $now->copy()->utc(),
                    ];
                    if ($consultationId) {
                        $attributes['consultation_id'] = $consultationId;
                    }

                    // Query directa: sin eventos de modelo (no debe disparar nada).
                    DB::table('appointments')
                        ->where('id', $appointment->id)
                        ->whereIn('status', Appointment::OPEN_STATUSES)
                        ->update($attributes);
                }
            });

        return $counts;
    }

    /** @return array{0: string, 1: string, 2: ?int} */
    private function resolve(Appointment $appointment): array
    {
        if ($appointment->consultation_id) {
            return [Appointment::STATUS_FINISHED, 'finished_linked', null];
        }

        $consultation = $this->linker->findConsultationFor($appointment);
        if ($consultation) {
            return [Appointment::STATUS_FINISHED, 'finished_linked', (int) $consultation->id];
        }

        $arrived = $appointment->arrived_at !== null
            || $appointment->is_in_office
            || in_array($appointment->status, [Appointment::STATUS_WAITING, Appointment::STATUS_IN_CONSULTATION], true);

        if ($arrived) {
            return [Appointment::STATUS_FINISHED, 'finished_arrived', null];
        }

        return [Appointment::STATUS_NO_SHOW, 'no_show', null];
    }
}
