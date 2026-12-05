<?php

namespace App\Domain\Clinical\Services;

use App\Models\ClinicalResult;
use App\Models\Doctor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Indicadores del tablero de inicio (acordados con el responsable del producto el 28-nov-2026): consultas por periodo, de primera vez y
 * subsecuentes, comparación contra el periodo anterior y regreso de los pacientes nuevos.
 *
 * Quién ve qué (alcance):
 *  - «propio»: el usuario tiene perfil de médico en el establecimiento actual (o rol Médico sin perfil). Sus consultas
 *    son las de sus perfiles `doctors` (`consultations.doctor_id`) y, cuando la consulta no trae médico, las que él
 *    capturó (`created_by_user_id`).
 *  - «establecimiento»: Super Admin o Administrador. Si además es médico, su valor por omisión es «propio» y elige el
 *    establecimiento (o un médico, «medico») con el selector de alcance; sin perfil de médico, entra al establecimiento.
 *  - «medico»: solo administración, un médico con cuenta del establecimiento actual. El alcance pedido se valida dos
 *    veces: en ShowDashboardRequest::authorize (403) y aquí (si no procede, se usa el de omisión).
 *  - «equipo»: sin perfil de médico ni rol de administración, pero miembro activo de un equipo (asistente): lo de sus
 *    médicos principales, como su agenda.
 *  - «ninguno»: personal sin consulta propia ni equipo (recepción, enfermería). Su tablero es la agenda y «Por
 *    atender»; no se calculan indicadores.
 *
 * Siempre acotado por `organization_id`. Son conteos agregados sin datos de pacientes: no se aplica
 * Consultation::visibleTo, que mete en un whereIn la lista completa de pacientes visibles (miles de ids) en cada
 * consulta. Por eso se cuentan también las consultas atendidas por el médico (su `doctor_id`) de pacientes que no
 * están en su pivote `doctor_patient` porque otra persona las capturó: son consultas suyas y aquí solo son un número.
 *
 * «Paciente nuevo» es nuevo PARA EL MÉDICO: la consulta es la primera de ese paciente con ese médico en todo el
 * historial del establecimiento (empate a la misma hora: gana el id menor). No se usa `visit_kind`, que es dato
 * clínico capturado (y en lo importado del sistema anterior va todo como SUBSECUENTE).
 *
 * `consulted_at` es hora de pared del establecimiento: los límites van como hora local
 * en texto, sin pasar a UTC.
 *
 * Costo medido (28-nov-2026, 516 mil consultas sintéticas, 400 mil en un establecimiento, MariaDB 12.2): médico, 12 meses
 * 21 ms por consultations_org_doctor_at_idx; establecimiento, 12 meses 1.3 s (1.6 s forzando el índice
 * (organization_id, consulted_at), por eso no se fuerza), 3 meses 0.4 s y 7 días 34 ms con ese índice elegido por el
 * planificador. Lo caro son las subconsultas por fila; lo acota la caché: el establecimiento caduca solo por tiempo.
 */
final class DashboardIndicatorsService
{
    /** Caché corta del encargo: 5 minutos por médico, establecimiento y periodo. */
    public const CACHE_SECONDS = 300;

    /** Valores del selector de alcance (además de «u{id de usuario}» para un médico). */
    public const SCOPE_MINE = 'mio';

    public const SCOPE_ESTABLISHMENT = 'establecimiento';

    private const ADMIN_ROLES = ['Super Admin', 'Administrador'];

    /** @var array<int, Collection<int, Doctor>> perfiles `doctors` por usuario, una lectura por petición */
    private array $profiles = [];

    /** @var array<int, Collection<int, Doctor>> médicos con cuenta por establecimiento, una lectura por petición */
    private array $doctorsByOrg = [];

    public function __construct(private readonly DashboardPeriodResolver $periods) {}

    /**
     * Clave del médico de una consulta, en SQL: el usuario de su perfil `doctors`; si el perfil no tiene usuario, el
     * propio perfil; si la consulta no trae médico, quien la capturó. Con «u»/«d» delante para que un id de usuario y
     * uno de perfil nunca se confundan. Sin médico ni capturista (usuario borrado), «x»: un médico desconocido común,
     * para que esas consultas no cuenten todas como primera vez.
     */
    public static function doctorKeySql(string $consultation, string $doctor): string
    {
        return "COALESCE(CONCAT('u', {$doctor}.user_id), CONCAT('d', {$consultation}.doctor_id), CONCAT('u', {$consultation}.created_by_user_id), 'x')";
    }

    /**
     * La misma clave que doctorKeySql(), pero leyendo el usuario del perfil con una subconsulta en lugar de un JOIN:
     * dentro de las subconsultas por fila solo se evalúa cuando hace falta.
     */
    private static function doctorKeyLookupSql(string $consultation): string
    {
        return "COALESCE(CONCAT('u', (SELECT kd.user_id FROM doctors kd WHERE kd.id = {$consultation}.doctor_id)),"
            ." CONCAT('d', {$consultation}.doctor_id), CONCAT('u', {$consultation}.created_by_user_id), 'x')";
    }

    /** «u12» → 12; cualquier otra cosa → null. */
    public static function doctorUserIdFrom(?string $scope): ?int
    {
        return $scope !== null && preg_match('/^u([1-9]\d{0,9})$/', $scope, $m) ? (int) $m[1] : null;
    }

    public function isAdmin(User $user): bool
    {
        return $user->hasAnyRole(self::ADMIN_ROLES);
    }

    public function hasDoctorProfileIn(User $user, int $orgId): bool
    {
        return $this->profilesOf($user)->contains(fn (Doctor $d) => (int) $d->organization_id === $orgId);
    }

    /** Es médico para el tablero: perfil `doctors` en el establecimiento o rol Médico. */
    public function isDoctor(User $user, int $orgId): bool
    {
        return $this->hasDoctorProfileIn($user, $orgId) || $user->hasRole('Médico');
    }

    /**
     * ¿Puede este usuario pedir ese alcance? Lo usa ShowDashboardRequest::authorize. «mio» o nada siempre (cae en su
     * alcance de omisión); el establecimiento o un médico, solo administración, y el médico tiene que ser del
     * establecimiento actual.
     */
    public function mayRequestScope(User $user, int $orgId, ?string $requested): bool
    {
        if ($requested === null || $requested === self::SCOPE_MINE) {
            return true;
        }
        if (! $this->isAdmin($user)) {
            return false;
        }
        if ($requested === self::SCOPE_ESTABLISHMENT) {
            return true;
        }
        $doctorUserId = self::doctorUserIdFrom($requested);

        return $doctorUserId !== null && $this->doctorsOf($orgId)->contains(fn (Doctor $d) => (int) $d->user_id === $doctorUserId);
    }

    /**
     * @return array{type: 'propio'|'medico'|'equipo'|'establecimiento'|'ninguno', user_ids: list<int>, doctor_ids: list<int>, label?: string}
     */
    public function scopeFor(User $user, int $orgId, ?string $requested = null): array
    {
        $userId = (int) $user->id;
        $ownDoctorIds = $this->profilesOf($user)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        // Lo que pide administración en el selector. Se vuelve a validar aquí aunque ya lo hizo el FormRequest.
        if ($requested !== null && $requested !== self::SCOPE_MINE && $this->mayRequestScope($user, $orgId, $requested)) {
            if ($requested === self::SCOPE_ESTABLISHMENT) {
                return ['type' => 'establecimiento', 'user_ids' => [], 'doctor_ids' => []];
            }
            $doctorUserId = (int) self::doctorUserIdFrom($requested);
            $doctor = $this->doctorsOf($orgId)->first(fn (Doctor $d) => (int) $d->user_id === $doctorUserId);

            return [
                'type' => 'medico',
                'user_ids' => [$doctorUserId],
                'doctor_ids' => Doctor::query()->where('user_id', $doctorUserId)->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
                'label' => $doctor?->name ?? '',
            ];
        }

        if ($this->hasDoctorProfileIn($user, $orgId)) {
            return ['type' => 'propio', 'user_ids' => [$userId], 'doctor_ids' => $ownDoctorIds];
        }

        if ($this->isAdmin($user)) {
            return ['type' => 'establecimiento', 'user_ids' => [], 'doctor_ids' => []];
        }

        $principals = DB::table('doctor_team_members')
            ->where('member_user_id', $userId)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->pluck('principal_user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($principals !== []) {
            $userIds = array_values(array_unique([$userId, ...$principals]));
            sort($userIds);

            return [
                'type' => 'equipo',
                'user_ids' => $userIds,
                'doctor_ids' => Doctor::query()->whereIn('user_id', $userIds)->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            ];
        }

        if ($user->hasRole('Médico')) {
            return ['type' => 'propio', 'user_ids' => [$userId], 'doctor_ids' => $ownDoctorIds];
        }

        return ['type' => 'ninguno', 'user_ids' => [], 'doctor_ids' => []];
    }

    /**
     * Opciones del selector de alcance, solo para administración: «Mi consulta» si es médico aquí, «Todo el
     * establecimiento» y cada médico con cuenta del establecimiento actual. Null para los demás.
     *
     * @param  array{type: string, user_ids: list<int>, doctor_ids: list<int>}  $scope
     * @return array{selected: string, options: list<array{value: string, label: string}>}|null
     */
    public function scopeChoices(User $user, int $orgId, array $scope): ?array
    {
        if (! $this->isAdmin($user)) {
            return null;
        }

        $mine = $this->hasDoctorProfileIn($user, $orgId);
        $options = $mine ? [['value' => self::SCOPE_MINE, 'label' => 'Mi consulta']] : [];
        $options[] = ['value' => self::SCOPE_ESTABLISHMENT, 'label' => 'Todo el establecimiento'];
        foreach ($this->doctorsOf($orgId) as $doctor) {
            if ((int) $doctor->user_id !== (int) $user->id) {
                $options[] = ['value' => 'u'.$doctor->user_id, 'label' => $doctor->name];
            }
        }

        $selected = match ($scope['type']) {
            'propio' => self::SCOPE_MINE,
            'medico' => 'u'.$scope['user_ids'][0],
            default => self::SCOPE_ESTABLISHMENT,
        };

        return ['selected' => $selected, 'options' => $options];
    }

    /**
     * Todo lo que pinta la sección de indicadores. `$now` va en la zona del establecimiento (orgNow()).
     *
     * @return array<string, mixed>
     */
    public function forUser(User $user, CarbonImmutable $now, ?string $requestedPeriod, ?string $requestedScope = null): array
    {
        $orgId = (int) ($user->current_organization_id ?? 0);
        $scope = $this->scopeFor($user, $orgId, $requestedScope);
        $choices = $this->scopeChoices($user, $orgId, $scope);

        if ($scope['type'] === 'ninguno') {
            return [
                'scope' => 'ninguno',
                'scope_label' => null,
                'scope_choices' => null,
                'period' => ['selected' => '7d', 'suggested' => '7d', 'options' => $this->periods->options(null)],
                'history' => null,
                'figures' => null,
            ];
        }

        $prefix = $this->cachePrefix($orgId, $scope, $now);

        // En arreglo: Cache::remember no guarda null y un médico sin consultas volvería a consultar en cada carga.
        $first = Cache::remember("{$prefix}:historia", self::CACHE_SECONDS, fn () => [
            'first' => $this->firstConsultedAt($orgId, $scope),
        ])['first'];

        $firstAt = $first !== null ? CarbonImmutable::parse($first, $now->getTimezone()) : null;
        $days = $this->periods->historyDays($firstAt, $now);
        $period = $this->periods->choose($requestedPeriod, $days);

        $figures = $days === null
            ? null
            : Cache::remember("{$prefix}:{$period}", self::CACHE_SECONDS, fn () => $this->figures($orgId, $scope, $period, $now, $firstAt));

        return [
            'scope' => $scope['type'],
            'scope_label' => $scope['label'] ?? null,
            'scope_choices' => $choices,
            'period' => [
                'selected' => $period,
                'suggested' => $this->periods->suggested($days),
                'options' => $this->periods->options($days),
            ],
            'history' => $firstAt === null ? null : [
                'first_consulted_on' => $firstAt->toDateString(),
                'days' => $days,
            ],
            'figures' => $figures,
        ];
    }

    /**
     * Resultados clínicos que llegaron en los últimos días, sin los importados del sistema anterior (`legacy_id`),
     * con la misma visibilidad que tenía la tarjeta: administración ve el establecimiento; los demás, los resultados
     * de sus pacientes visibles. No hay concepto de «revisado» en `clinical_results`: esto no es «pendientes».
     */
    public function recentResults(User $user, int $days = 7): int
    {
        $query = ClinicalResult::query()
            ->where('organization_id', (int) ($user->current_organization_id ?? 0))
            ->whereNull('legacy_id')
            ->where('created_at', '>=', now()->subDays($days));

        if (! $user->hasAnyRole(self::ADMIN_ROLES)) {
            $query->whereHas('patient', fn ($patients) => $patients->visibleTo($user));
        }

        return $query->count();
    }

    /**
     * @param  array{type: string, user_ids: list<int>, doctor_ids: list<int>}  $scope
     * @return array<string, mixed>
     */
    private function figures(int $orgId, array $scope, string $period, CarbonImmutable $now, CarbonImmutable $firstAt): array
    {
        $window = $this->periods->window($period, $now);
        $rows = $this->aggregate($orgId, $scope, $window);

        $buckets = [];
        $total = 0;
        $firstTime = 0;
        foreach ($window['buckets'] as $i => $bucket) {
            $row = $rows[$i] ?? null;
            $t = (int) ($row->total ?? 0);
            $f = (int) ($row->first_time ?? 0);
            $total += $t;
            $firstTime += $f;
            $buckets[] = [
                'label' => $bucket['label'],
                'title' => $bucket['title'],
                'partial' => $bucket['partial'],
                'total' => $t,
                'first_time' => $f,
                'follow_up' => $t - $f,
            ];
        }

        $previous = $rows[-1] ?? null;
        $previousTotal = (int) ($previous->total ?? 0);
        $previousFirst = (int) ($previous->first_time ?? 0);
        $comparable = $firstAt->startOfDay()->lessThanOrEqualTo($window['previous_start']);

        return [
            'range' => [
                'from' => $window['start']->toDateString(),
                'to' => $window['end']->subDay()->toDateString(),
            ],
            'buckets' => $buckets,
            'totals' => [
                'consultations' => $total,
                'first_time' => $firstTime,
                'follow_up' => $total - $firstTime,
            ],
            'comparison' => $comparable
                ? [
                    'available' => true,
                    'previous_total' => $previousTotal,
                    'delta_pct' => $previousTotal > 0 ? (int) round(($total - $previousTotal) * 100 / $previousTotal) : null,
                    'range_label' => $this->periods->shortRange($window['previous_start'], $window['previous_end']),
                ]
                : [
                    'available' => false,
                    'needs' => $this->periods->comparisonNeeds($period),
                ],
            'returning' => $comparable && $previousFirst > 0
                ? ['new_previous' => $previousFirst, 'returned' => (int) ($previous->returned ?? 0)]
                : null,
        ];
    }

    /**
     * La consulta agrupada: una fila por barra del periodo y una (-1) para el periodo anterior, con total, primeras
     * veces y, en el anterior, cuántos de los nuevos ya volvieron con el mismo médico.
     *
     * Query Builder sobre `consultations as c` y no Eloquent: el alias rompe la columna calificada de SoftDeletes
     * (`consultations.deleted_at`), las subconsultas correlacionadas necesitan alias propios y el global scope
     * DoctorPatientScope no aplica a un conteo sin datos de pacientes (ver el encabezado de la clase). Por eso el
     * borrado lógico va explícito.
     *
     * @param  array{type: string, user_ids: list<int>, doctor_ids: list<int>}  $scope
     * @param  array<string, mixed>  $window
     * @return array<int, object>
     */
    private function aggregate(int $orgId, array $scope, array $window): array
    {
        $fmt = fn (CarbonImmutable $d) => $d->format('Y-m-d H:i:s');

        // Barra de cada consulta: -1 si cae en el periodo anterior; 0..n-1 en el actual. El WHERE ya deja fuera el
        // hueco entre los dos (por ejemplo del 29 al 31 de octubre en «Este mes»).
        $case = 'CASE WHEN c.consulted_at < ? THEN -1';
        $bindings = [$fmt($window['start'])];
        $last = count($window['buckets']) - 1;
        foreach ($window['buckets'] as $i => $bucket) {
            if ($i === $last) {
                $case .= " ELSE {$i} END";
            } else {
                $case .= " WHEN c.consulted_at < ? THEN {$i}";
                $bindings[] = $fmt($bucket['end']);
            }
        }

        // Mismo médico: con el mismo perfil (`doctor_id`) ya lo es, sin leer `doctors`; solo si el perfil difiere (otro
        // perfil del mismo usuario, o consulta sin médico) se calcula la clave completa. El OR se evalúa en ese orden.
        $keyC = self::doctorKeySql('c', 'cd');
        $earlier = 'SELECT 1 FROM consultations p'
            .' WHERE p.patient_id = c.patient_id AND p.organization_id = c.organization_id AND p.deleted_at IS NULL'
            .' AND (p.consulted_at < c.consulted_at OR (p.consulted_at = c.consulted_at AND p.id < c.id))'
            .' AND (p.doctor_id = c.doctor_id OR '.self::doctorKeyLookupSql('p').' = '.$keyC.')';

        $inner = DB::table('consultations as c')
            ->leftJoin('doctors as cd', 'cd.id', '=', 'c.doctor_id')
            ->where('c.organization_id', $orgId)
            ->whereNull('c.deleted_at')
            ->where(fn (Builder $w) => $w
                ->where(fn (Builder $a) => $a
                    ->where('c.consulted_at', '>=', $fmt($window['previous_start']))
                    ->where('c.consulted_at', '<', $fmt($window['previous_end'])))
                ->orWhere(fn (Builder $b) => $b
                    ->where('c.consulted_at', '>=', $fmt($window['start']))
                    ->where('c.consulted_at', '<', $fmt($window['end']))));
        $this->applyScope($inner, $scope);
        $inner->select(['c.id', 'c.patient_id', 'c.organization_id', 'c.doctor_id', 'c.consulted_at'])
            ->selectRaw("{$keyC} AS doctor_key")
            ->selectRaw("{$case} AS bucket", $bindings)
            ->selectRaw("CASE WHEN NOT EXISTS ({$earlier}) THEN 1 ELSE 0 END AS is_first");

        $later = 'SELECT 1 FROM consultations q'
            .' WHERE q.patient_id = t.patient_id AND q.organization_id = t.organization_id AND q.deleted_at IS NULL'
            .' AND (q.consulted_at > t.consulted_at OR (q.consulted_at = t.consulted_at AND q.id > t.id))'
            .' AND q.consulted_at < ?'
            .' AND (q.doctor_id = t.doctor_id OR '.self::doctorKeyLookupSql('q').' = t.doctor_key)';

        return DB::query()
            ->fromSub($inner, 't')
            ->selectRaw('t.bucket, COUNT(*) AS total, SUM(t.is_first) AS first_time')
            ->selectRaw("SUM(CASE WHEN t.bucket = -1 AND t.is_first = 1 AND EXISTS ({$later}) THEN 1 ELSE 0 END) AS returned", [$fmt($window['end'])])
            ->groupBy('t.bucket')
            ->get()
            ->keyBy(fn ($row) => (int) $row->bucket)
            ->all();
    }

    /** @param  array{type: string, user_ids: list<int>, doctor_ids: list<int>}  $scope */
    private function firstConsultedAt(int $orgId, array $scope): ?string
    {
        $query = DB::table('consultations as c')
            ->where('c.organization_id', $orgId)
            ->whereNull('c.deleted_at');

        if ($scope['type'] === 'establecimiento') {
            // La primera no borrada en orden de fecha: el planificador va por (organization_id, consulted_at) y para.
            $first = $query->orderBy('c.consulted_at')->limit(1)->value('c.consulted_at');

            return $first === null ? null : (string) $first;
        }

        $this->applyScope($query, $scope);
        $min = $query->min('c.consulted_at');

        return $min === null ? null : (string) $min;
    }

    /** @return Collection<int, Doctor> */
    private function profilesOf(User $user): Collection
    {
        return $this->profiles[(int) $user->id] ??= Doctor::query()
            ->where('user_id', (int) $user->id)
            ->get(['id', 'organization_id']);
    }

    /** @return Collection<int, Doctor> médicos con cuenta del establecimiento, por nombre */
    private function doctorsOf(int $orgId): Collection
    {
        return $this->doctorsByOrg[$orgId] ??= Doctor::query()
            ->where('organization_id', $orgId)
            ->whereNotNull('user_id')
            ->orderBy('first_name')
            ->orderBy('paternal_last_name')
            ->get(['id', 'user_id', 'first_name', 'paternal_last_name', 'maternal_last_name']);
    }

    /** @param  array{type: string, user_ids: list<int>, doctor_ids: list<int>}  $scope */
    private function applyScope(Builder $query, array $scope): void
    {
        if ($scope['type'] === 'establecimiento') {
            return;
        }

        $query->where(function (Builder $w) use ($scope) {
            if ($scope['doctor_ids'] !== []) {
                $w->whereIn('c.doctor_id', $scope['doctor_ids']);
            }
            $w->orWhere(fn (Builder $own) => $own
                ->whereNull('c.doctor_id')
                ->whereIn('c.created_by_user_id', $scope['user_ids']));
        });
    }

    /**
     * Prefijo de caché: establecimiento, alcance (quién), huella de sus consultas y día local. Al cambiar el día
     * cambian las barras; al crearse una consulta del médico cambia la huella y la caché deja de servir.
     *
     * @param  array{type: string, user_ids: list<int>, doctor_ids: list<int>}  $scope
     */
    private function cachePrefix(int $orgId, array $scope, CarbonImmutable $now): string
    {
        $who = md5(json_encode([$scope['user_ids'], $scope['doctor_ids']]));
        $fingerprint = md5($this->fingerprint($scope));

        return "tablero:v1:{$orgId}:{$scope['type']}:{$who}:{$fingerprint}:{$now->format('Y-m-d')}";
    }

    /**
     * Huella que cambia cuando se crea una consulta del alcance, por cualquier camino (formulario, Residente,
     * herramienta MCP), sin depender de un evento: el id más alto por cada perfil `doctors` y por cada capturista.
     * Sale de la última entrada de los índices de llave foránea (doctor_id, id) y (created_by_user_id, id), sin
     * recorrer filas; una sola consulta SQL de costo constante. Editar o borrar una consulta no la mueve: eso lo cubre
     * la caducidad de 5 minutos.
     *
     * El establecimiento no lleva huella: caduca solo por tiempo. Con huella, cada consulta nueva de cualquier médico
     * lo invalidaba y en horas de trabajo casi cada carga de administración recalculaba.
     *
     * @param  array{type: string, user_ids: list<int>, doctor_ids: list<int>}  $scope
     */
    private function fingerprint(array $scope): string
    {
        if ($scope['type'] === 'establecimiento') {
            return 'e';
        }

        $query = DB::query();
        foreach ($scope['doctor_ids'] as $i => $doctorId) {
            $query->selectSub(fn (Builder $q) => $q->from('consultations')->where('doctor_id', $doctorId)->selectRaw('MAX(id)'), "d{$i}");
        }
        foreach ($scope['user_ids'] as $i => $userId) {
            $query->selectSub(fn (Builder $q) => $q->from('consultations')->where('created_by_user_id', $userId)->selectRaw('MAX(id)'), "u{$i}");
        }

        return implode(':', array_map(fn ($v) => (string) $v, (array) $query->first()));
    }
}
