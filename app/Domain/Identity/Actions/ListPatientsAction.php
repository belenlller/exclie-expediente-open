<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\DTOs\PatientListFiltersDTO;
use App\Domain\Identity\Services\PatientSearchService;
use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Arma la lista de pacientes. Tres modos:
 * - con término: la búsqueda común de pacientes (`PatientSearchService`), en orden de relevancia;
 * - sin término y con filtros (sexo, grupo de edad): todos los pacientes visibles que cumplen, en orden alfabético;
 * - sin nada: «Pacientes del día» (con cita hoy) y los prospectos (citas de hoy sin paciente capturado).
 * Todo pasa por `Patient::visibleTo`.
 */
class ListPatientsAction
{
    public const PER_PAGE = 15;

    /** Tope de resultados de una búsqueda; más allá se pide afinar el término. */
    public const SEARCH_LIMIT = 300;

    public function __construct(private readonly PatientSearchService $search) {}

    /**
     * @return array{patients: LengthAwarePaginator, prospects: array, search_truncated: bool}
     */
    public function execute(User $user, PatientListFiltersDTO $filters): array
    {
        $constrain = fn (Builder $q) => $this->applyFilters($q, $filters);
        // La zona de la organización se lee una vez: `orgTimezone()` consulta la base en cada llamada.
        $timezone = orgTimezone();
        $prospects = [];
        $truncated = false;

        if ($filters->search !== '') {
            $result = $this->search->search($user, $filters->search, self::SEARCH_LIMIT, $constrain);
            $truncated = $result['truncated'];
            $patients = $this->paginateIds($user, $result['ids'], $filters->page);
        } elseif ($filters->hasFilters()) {
            $query = $this->withSummary(Patient::visibleTo($user));
            $constrain($query);
            $patients = $this->paginateWithinRange($query
                ->orderBy('patients.first_name')
                ->orderBy('patients.paternal_last_name')
                ->orderBy('patients.id'), $filters->page);
        } else {
            [$patients, $prospects] = $this->dayMode($user, $filters->page, $timezone);
        }

        $isDayMode = $filters->isDayMode();
        $patients->through(fn (Patient $patient) => $this->present($patient, $isDayMode, $timezone));

        return [
            'patients' => $patients,
            'prospects' => $prospects,
            'search_truncated' => $truncated,
        ];
    }

    private function applyFilters(Builder $query, PatientListFiltersDTO $filters): void
    {
        if ($filters->sex !== null) {
            $query->where('patients.sex', $filters->sex);
        }

        if ($filters->ageGroup !== null) {
            // Fecha de corte en la zona de la organización: cumple 18 hoy → ya es adulto.
            $today = orgNow()->startOfDay();
            $limit18 = $today->copy()->subYears(18)->toDateString();
            $limit65 = $today->copy()->subYears(65)->toDateString();

            match ($filters->ageGroup) {
                'pediatric' => $query->where('patients.birth_date', '>', $limit18),
                'adult' => $query->where('patients.birth_date', '<=', $limit18)->where('patients.birth_date', '>', $limit65),
                'senior' => $query->where('patients.birth_date', '<=', $limit65),
            };
        }
    }

    /** Pagina una lista de ids ya ordenada y visible; carga solo la página pedida. */
    private function paginateIds(User $user, array $ids, int $page): LengthAwarePaginator
    {
        $lastPage = max(1, (int) ceil(count($ids) / self::PER_PAGE));
        $page = min(max(1, $page), $lastPage);
        $pageIds = array_slice($ids, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        $rows = collect();
        if ($pageIds !== []) {
            $position = array_flip($pageIds);
            $rows = $this->withSummary(Patient::visibleTo($user))
                ->whereIn('patients.id', $pageIds)
                ->get()
                ->sortBy(fn (Patient $p) => $position[$p->id] ?? PHP_INT_MAX)
                ->values();
        }

        return (new LengthAwarePaginator($rows, count($ids), self::PER_PAGE, $page, [
            'path' => request()->url(),
            'pageName' => 'page',
        ]))->withQueryString();
    }

    /** Pacientes con cita hoy, en orden de la agenda, y prospectos (citas sin paciente capturado). */
    /** Pagina y, si la página pedida queda más allá de la última, entrega la última (como la búsqueda con término). */
    private function paginateWithinRange(Builder $query, int $page): LengthAwarePaginator
    {
        $patients = (clone $query)->paginate(self::PER_PAGE, ['*'], 'page', $page)->withQueryString();

        if ($patients->total() > 0 && $page > $patients->lastPage()) {
            $patients = $query->paginate(self::PER_PAGE, ['*'], 'page', $patients->lastPage())->withQueryString();
        }

        return $patients;
    }

    private function dayMode(User $user, int $page, string $timezone): array
    {
        $authUserId = (int) $user->id;
        $orgId = (int) $user->current_organization_id;
        [$todayStart, $todayEnd] = orgTodayRangeUtc();

        // Visibilidad de citas según rol:
        // - Médico: citas donde user_id = él o doctor_id ∈ sus doctores.
        // - Asistente/Recepción/Enfermería: lo de los médicos de su equipo (doctor_team_members.principal_user_id),
        //   para ver la misma agenda y pacientes del día que su médico.
        // - Super Admin / Administrador: cualquier cita de la organización.
        $isAdminLike = $user->hasAnyRole(['Super Admin', 'Administrador']);

        $teamPrincipals = DB::table('doctor_team_members')
            ->where('member_user_id', $authUserId)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id')
            ->all();
        $authorizedUserIds = array_values(array_unique(array_merge([$authUserId], $teamPrincipals)));

        $authorizedDoctorIds = Doctor::query()->whereIn('user_id', $authorizedUserIds)->pluck('id')->all();

        $orgUserIds = $isAdminLike
            ? User::query()->where('current_organization_id', $orgId)->pluck('id')->all()
            : [];

        $visibility = function ($q, string $table = 'appointments') use ($authorizedUserIds, $authorizedDoctorIds, $isAdminLike, $orgUserIds) {
            if ($isAdminLike && ! empty($orgUserIds)) {
                $q->whereIn($table.'.user_id', $orgUserIds);

                return;
            }
            $q->whereIn($table.'.user_id', $authorizedUserIds);
            if (! empty($authorizedDoctorIds)) {
                $q->orWhereIn($table.'.doctor_id', $authorizedDoctorIds);
            }
        };

        $query = $this->withSummary(Patient::visibleTo($user))
            ->whereHas('appointments', function ($q) use ($todayStart, $todayEnd, $visibility) {
                $q->whereBetween('appointments.start', [$todayStart, $todayEnd])
                    ->where(fn ($w) => $visibility($w));
            })
            ->addSelect([
                // Hora de la primera cita del día → orden cronológico de la agenda.
                'next_appointment_today' => Appointment::select('start')
                    ->whereColumn('patient_id', 'patients.id')
                    ->whereBetween('start', [$todayStart, $todayEnd])
                    ->orderBy('start')
                    ->limit(1),
            ])
            ->orderBy('next_appointment_today');

        $patients = $this->paginateWithinRange($query, $page);

        $prospects = Appointment::query()
            ->whereBetween('start', [$todayStart, $todayEnd])
            ->whereNull('patient_id')
            ->whereNotNull('patient_name')
            ->where('patient_name', '!=', '')
            ->where(fn ($q) => $visibility($q))
            ->orderBy('start')
            ->get(['id', 'start', 'end', 'patient_name', 'phone', 'phone2', 'notes'])
            // Heurística antirruido: al menos 3 letras (descarta «1500», «2:00»).
            ->filter(fn ($a) => mb_strlen(preg_replace('/[^\p{L}]/u', '', trim((string) $a->patient_name))) >= 3)
            ->map(fn ($a) => [
                'appointment_id' => $a->id,
                'name' => $a->patient_name,
                'start' => $a->start?->timezone($timezone)->format('H:i'),
                'phone' => $a->phone ?: $a->phone2,
                'notes' => $a->notes,
            ])
            ->values()
            ->all();

        return [$patients, $prospects];
    }

    /** Columnas resumidas de cada fila: primera y última consulta, total de consultas y estado del portal. */
    private function withSummary(Builder $query): Builder
    {
        return $query->select('patients.*')->addSelect([
            'first_consultation_at' => Consultation::select('consulted_at')
                ->whereColumn('patient_id', 'patients.id')
                ->orderBy('consulted_at', 'asc')
                ->limit(1),
            'last_consultation_at' => Consultation::select('consulted_at')
                ->whereColumn('patient_id', 'patients.id')
                ->orderBy('consulted_at', 'desc')
                ->limit(1),
            'consultations_count' => Consultation::selectRaw('count(*)')
                ->whereColumn('patient_id', 'patients.id'),
            'portal_user_active' => User::select('is_active')
                ->whereColumn('id', 'patients.user_id')
                ->limit(1),
            'portal_last_login' => User::select('last_login_at')
                ->whereColumn('id', 'patients.user_id')
                ->limit(1),
        ]);
    }

    private function present(Patient $patient, bool $isDayMode, string $timezone): array
    {
        return [
            'id' => $patient->id,
            'public_id' => $patient->public_id,
            'first_name' => $patient->first_name,
            'paternal_last_name' => $patient->paternal_last_name,
            'maternal_last_name' => $patient->maternal_last_name,
            'sex' => in_array($patient->sex, PatientListFiltersDTO::SEXES, true) ? $patient->sex : null,
            'birth_date' => $patient->birth_date?->format('Y-m-d'),
            'curp' => $patient->curp,
            'email' => $patient->email,
            'mobile_phone' => $patient->mobile_phone,
            'profile_photo_path' => $patient->profile_photo_path,
            'first_consultation_at' => $patient->first_consultation_at,
            'last_consultation_at' => $patient->last_consultation_at,
            'consultations_count' => (int) $patient->consultations_count,
            'next_appointment_today' => $isDayMode && $patient->next_appointment_today
                ? Carbon::parse($patient->next_appointment_today)->timezone($timezone)->format('H:i')
                : null,
            'has_portal_account' => $patient->user_id !== null,
            'portal_status' => $this->portalStatus($patient),
            'portal_last_login' => $patient->portal_last_login
                ? Carbon::parse($patient->portal_last_login)->format('Y-m-d H:i')
                : null,
        ];
    }

    /**
     * Estado de la cuenta de portal para el médico (antes `PatientController::computePortalStatus`):
     * no_account sin cuenta; disabled con cuenta desactivada; never_logged si nunca entró; active si entró en los
     * últimos 30 días; inactive si no entra hace más de 30.
     */
    private function portalStatus(Patient $patient): string
    {
        if (! $patient->user_id) {
            return 'no_account';
        }
        if ($patient->portal_user_active === 0 || $patient->portal_user_active === false) {
            return 'disabled';
        }
        if (! $patient->portal_last_login) {
            return 'never_logged';
        }

        return now()->diffInDays(Carbon::parse($patient->portal_last_login)) <= 30 ? 'active' : 'inactive';
    }
}
