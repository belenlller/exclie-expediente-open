<?php

namespace App\Domain\Scheduling\Services;

use App\Domain\Clinical\Services\DashboardIndicatorsService;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agenda del día para el tablero de inicio.
 *
 * Misma visibilidad que la Agenda (Appointment::scopeVisibleInAgendaOf) y el día en la zona del establecimiento
 * (`appointments.start` se guarda en UTC). «Primera vez» es primera vez CON EL MÉDICO DE LA CITA, como en los
 * indicadores, y se resuelve con una sola consulta para todas las citas (antes era una consulta por cita y decía
 * «sin consultas con nadie»).
 */
final class DashboardAgendaService
{
    private const ATTENDED = [Appointment::STATUS_FINISHED, Appointment::STATUS_COMPLETED_LEGACY];

    /**
     * @return list<array{id: int, time: string, patient_name: string, patient_id: ?int, is_new_patient: bool,
     *     appointment_type: string, status: string, status_label: string, attended: bool, is_next: bool}>
     */
    public function forToday(User $user, CarbonImmutable $now): array
    {
        $tz = $now->getTimezone();
        $from = $now->startOfDay();
        $to = $from->addDay();

        $appointments = Appointment::query()
            ->visibleInAgendaOf($user)
            ->where('start', '>=', $from->utc()->format('Y-m-d H:i:s'))
            ->where('start', '<', $to->utc()->format('Y-m-d H:i:s'))
            ->whereNotIn('status', [Appointment::STATUS_CANCELED, Appointment::STATUS_NO_SHOW])
            ->with([
                'patient:id,first_name,paternal_last_name,maternal_last_name',
                'appointmentType:id,name',
                'doctorProfile:id,user_id',
            ])
            ->orderBy('start')
            ->get();

        $seen = $this->doctorsSeenByPatient($appointments, (int) ($user->current_organization_id ?? 0), $from);

        $nextFound = false;

        return $appointments->map(function (Appointment $a) use ($tz, $now, $seen, &$nextFound) {
            $open = in_array($a->status, Appointment::OPEN_STATUSES, true);
            $endsAt = $a->end ?? $a->start->copy()->addMinutes(30);
            $isNext = ! $nextFound && $open && $endsAt->greaterThanOrEqualTo($now);
            $nextFound = $nextFound || $isNext;

            return [
                'id' => (int) $a->id,
                'time' => $a->start->copy()->setTimezone($tz)->format('H:i'),
                'patient_name' => (string) $a->patient_display_name,
                'patient_id' => $a->patient_id ? (int) $a->patient_id : null,
                'is_new_patient' => $a->patient_id
                    ? ! isset($seen[(int) $a->patient_id][$this->appointmentDoctorKey($a)])
                    : false,
                'appointment_type' => $a->appointmentType?->name ?? 'Consulta',
                'status' => (string) $a->status,
                'status_label' => $a->status_label,
                'attended' => in_array($a->status, self::ATTENDED, true),
                'is_next' => $isNext,
            ];
        })->values()->all();
    }

    /**
     * Médicos (con la clave de DashboardIndicatorsService::doctorKeySql) que ya vieron a cada paciente de las citas
     * antes de hoy. Una sola consulta.
     *
     * @param  Collection<int, Appointment>  $appointments
     * @return array<int, array<string, true>>
     */
    private function doctorsSeenByPatient(Collection $appointments, int $orgId, CarbonImmutable $todayStart): array
    {
        $patientIds = $appointments->pluck('patient_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($patientIds === []) {
            return [];
        }

        $rows = DB::table('consultations as c')
            ->leftJoin('doctors as cd', 'cd.id', '=', 'c.doctor_id')
            ->whereIn('c.patient_id', $patientIds)
            ->where('c.organization_id', $orgId)
            ->whereNull('c.deleted_at')
            ->where('c.consulted_at', '<', $todayStart->format('Y-m-d H:i:s'))
            ->distinct()
            ->selectRaw('c.patient_id, '.DashboardIndicatorsService::doctorKeySql('c', 'cd').' AS doctor_key')
            ->get();

        $seen = [];
        foreach ($rows as $row) {
            if ($row->doctor_key !== null) {
                $seen[(int) $row->patient_id][(string) $row->doctor_key] = true;
            }
        }

        return $seen;
    }

    /** Misma clave que las consultas: usuario del perfil del médico, el perfil sin usuario o quien tiene la cita. */
    private function appointmentDoctorKey(Appointment $a): string
    {
        $doctorUserId = $a->doctorProfile?->user_id;
        if ($doctorUserId) {
            return 'u'.$doctorUserId;
        }

        return $a->doctor_id ? 'd'.$a->doctor_id : 'u'.$a->user_id;
    }
}
