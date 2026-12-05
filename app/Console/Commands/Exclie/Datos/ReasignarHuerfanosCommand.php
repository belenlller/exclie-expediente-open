<?php

namespace App\Console\Commands\Exclie\Datos;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Models\AuditLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pacientes sin fila en doctor_patient: con el scope de visibilidad ningún médico los ve (solo quien
 * los creó). Deduce el médico dueño y crea la fila owner. ENSAYO por defecto; --apply escribe.
 *
 * Reglas, en orden (la primera que resuelve gana):
 *  (a) consultas: doctors.user_id de consultations.doctor_id; si no, consultations.created_by_user_id
 *      cuando ese usuario es médico de la organización. Si hubo varios médicos, todos quedan owner
 *      (mismo criterio que exclie:build-doctor-patient-pivot).
 *  (b) patients.created_by_user_id si es médico de la misma organización (fila en doctors o rol Médico
 *      con membresía en la org).
 *  (c) solo con --incluir-equipo: si quien lo creó es asistente/recepción con UN solo médico principal
 *      activo en doctor_team_members, ese médico (es la regla actual del alta, pero la membresía es la
 *      de hoy, no la de cuando se creó el paciente: por eso es opcional).
 *
 * Las filas nuevas llevan legacy_origin='reasignar_huerfanos' (permite revertir con un DELETE por
 * ese valor) y cada paciente queda en audit_logs (action patient.owner_reassigned).
 * Query builder: sin eventos ni Scout (doctor_patient no está en el índice de Meilisearch).
 */
class ReasignarHuerfanosCommand extends Command
{
    public const ORIGIN = 'reasignar_huerfanos';

    protected $signature = 'exclie:datos:reasignar-huerfanos
        {--apply : Escribir (sin esto, solo ensayo)}
        {--org= : Limitar a una organización}
        {--incluir-equipo : Regla (c): médico principal único del asistente que lo creó}
        {--incluir-borrados : Incluir pacientes con soft delete}
        {--chunk=1000 : Pacientes por lote}
        {--dir= : Carpeta de salida}';

    protected $description = 'Asigna médico dueño (doctor_patient owner) a pacientes sin pivote (ensayo por defecto)';

    /** @var array<int, array<int, true>> org => user_id médico */
    private array $doctorsByOrg = [];

    /** @var array<int, int> doctor_id => user_id */
    private array $doctorUser = [];

    /** @var array<int, int> doctors.id => organization_id */
    private array $doctorOrg = [];

    /** @var array<int, array<int, list<int>>> org => member_user_id => principal_user_ids */
    private array $principals = [];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $out = new DataFixOutput('reasignar-huerfanos', $apply, $this->option('dir'));
        $this->loadMaps();

        $report = [
            'generado' => now()->toIso8601String(),
            'modo' => $apply ? 'APLICADO' : 'ENSAYO',
            'incluir_equipo' => (bool) $this->option('incluir-equipo'),
            'huerfanos' => 0,
            'resueltos' => ['a_consultas' => 0, 'b_creador_medico' => 0, 'c_equipo' => 0],
            'filas_doctor_patient' => 0,
            'duenos_inactivos_o_borrados' => 0,
            'sin_resolver' => ['total' => 0, 'sin_creador' => 0, 'creador_no_medico' => 0, 'equipo_ambiguo' => 0, 'ids' => []],
            'por_organizacion' => [],
        ];
        $inactive = DB::table('users')->where(fn ($q) => $q->whereNotNull('deleted_at')->orWhere('is_active', false))->pluck('id')->flip()->all();

        $query = DB::table('patients as p')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('doctor_patient as dp')->whereColumn('dp.patient_id', 'p.id'))
            ->select(['p.id', 'p.organization_id', 'p.created_by_user_id']);
        if (! $this->option('incluir-borrados')) {
            $query->whereNull('p.deleted_at');
        }
        if ($this->option('org')) {
            $query->where('p.organization_id', (int) $this->option('org'));
        }

        $query->chunkById(max(100, (int) $this->option('chunk')), function ($patients) use (&$report, $apply, $out, $inactive) {
            $byConsult = $this->doctorsFromConsultations($patients->pluck('id')->all());
            $rows = [];
            $audits = [];
            foreach ($patients as $p) {
                $id = (int) $p->id;
                $org = (int) $p->organization_id;
                $report['huerfanos']++;
                $report['por_organizacion'][$org]['huerfanos'] = ($report['por_organizacion'][$org]['huerfanos'] ?? 0) + 1;

                [$rule, $users, $why] = $this->resolve($id, $org, $p->created_by_user_id ? (int) $p->created_by_user_id : null, $byConsult[$id] ?? []);
                if ($rule === null) {
                    $report['sin_resolver']['total']++;
                    $report['sin_resolver'][$why]++;
                    if (count($report['sin_resolver']['ids']) < 5000) {
                        $report['sin_resolver']['ids'][] = $id;
                    }

                    continue;
                }
                $report['resueltos'][$rule]++;
                $report['por_organizacion'][$org]['resueltos'] = ($report['por_organizacion'][$org]['resueltos'] ?? 0) + 1;
                foreach ($users as $u) {
                    $report['filas_doctor_patient']++;
                    if (isset($inactive[$u])) {
                        $report['duenos_inactivos_o_borrados']++;
                    }
                    $rows[] = [
                        'patient_id' => $id, 'user_id' => $u, 'role' => 'owner', 'legacy_origin' => self::ORIGIN,
                        'access_granted_at' => now(), 'notes' => "Reasignado automáticamente (regla $rule) por exclie:datos:reasignar-huerfanos",
                        'created_at' => now(), 'updated_at' => now(),
                    ];
                }
                $audits[] = [
                    'organization_id' => $org, 'actor_user_id' => null, 'action' => 'patient.owner_reassigned',
                    'entity_type' => 'App\\Models\\Patient', 'entity_id' => $id, 'ip_address' => null, 'user_agent' => 'artisan',
                    'context' => ['regla' => $rule, 'user_ids' => $users, 'comando' => 'exclie:datos:reasignar-huerfanos'],
                ];
            }
            if ($apply && $rows) {
                DB::transaction(function () use ($rows, $audits, $out) {
                    DB::table('doctor_patient')->insertOrIgnore($rows);
                    // Un renglón por paciente; se insertan en esta transacción y se sellan después del commit.
                    foreach ($audits as $a) {
                        CadenaDeHuellas::agregar(new AuditLog($a), $a['organization_id'] !== null ? (int) $a['organization_id'] : null);
                    }
                    foreach ($rows as $r) {
                        $out->backupRow('doctor_patient', ['patient_id' => $r['patient_id'], 'user_id' => $r['user_id'], 'accion' => 'insert']);
                    }
                }, attempts: 3);
            }
        }, 'p.id', 'id');

        $this->table(['Concepto', 'Pacientes'], [
            ['Huérfanos', $report['huerfanos']],
            ['(a) por consultas', $report['resueltos']['a_consultas']],
            ['(b) creador médico', $report['resueltos']['b_creador_medico']],
            ['(c) equipo'.($this->option('incluir-equipo') ? '' : ' — desactivada'), $report['resueltos']['c_equipo']],
            ['Sin resolver', $report['sin_resolver']['total']],
            ['Filas doctor_patient '.($apply ? 'insertadas' : 'a insertar'), $report['filas_doctor_patient']],
            ['…de ellas con dueño inactivo/borrado', $report['duenos_inactivos_o_borrados']],
        ]);
        if ($apply) {
            DataFixOutput::audit('data_fix.reasignar_huerfanos', null, null, ['carpeta' => $out->dir, 'resueltos' => $report['resueltos'], 'sin_resolver' => $report['sin_resolver']['total']]);
        }
        $this->line('Reporte: '.$out->writeReport($report));

        return self::SUCCESS;
    }

    private function loadMaps(): void
    {
        foreach (DB::table('doctors')->whereNotNull('user_id')->get(['id', 'user_id', 'organization_id']) as $d) {
            $this->doctorUser[(int) $d->id] = (int) $d->user_id;
            $this->doctorOrg[(int) $d->id] = (int) $d->organization_id;
            $this->doctorsByOrg[(int) $d->organization_id][(int) $d->user_id] = true;
        }
        // Rol Médico sin fila en doctors: cuenta si pertenece a la organización.
        $medicos = DB::table('model_has_roles as mr')->join('roles as r', 'r.id', '=', 'mr.role_id')
            ->where('r.name', 'Médico')->where('mr.model_type', 'like', '%User')->pluck('mr.model_id')->all();
        if ($medicos) {
            foreach (DB::table('organization_user')->whereIn('user_id', $medicos)->get(['organization_id', 'user_id']) as $m) {
                $this->doctorsByOrg[(int) $m->organization_id][(int) $m->user_id] = true;
            }
            foreach (DB::table('users')->whereIn('id', $medicos)->whereNotNull('current_organization_id')->get(['id', 'current_organization_id']) as $u) {
                $this->doctorsByOrg[(int) $u->current_organization_id][(int) $u->id] = true;
            }
        }
        if ($this->option('incluir-equipo')) {
            foreach (DB::table('doctor_team_members')->where('status', 'active')->whereNull('removed_at')->get(['organization_id', 'principal_user_id', 'member_user_id']) as $t) {
                $this->principals[(int) $t->organization_id][(int) $t->member_user_id][] = (int) $t->principal_user_id;
            }
        }
    }

    /** @return array<int, list<int>> patient_id => user_ids de médicos de sus consultas (misma org) */
    private function doctorsFromConsultations(array $patientIds): array
    {
        $map = [];
        $rows = DB::table('consultations as c')->join('patients as p', 'p.id', '=', 'c.patient_id')
            ->whereIn('c.patient_id', $patientIds)
            ->select(['c.patient_id', 'c.doctor_id', 'c.created_by_user_id', 'p.organization_id'])->distinct()->get();
        foreach ($rows as $r) {
            $org = (int) $r->organization_id;
            $u = null;
            if ($r->doctor_id && isset($this->doctorUser[(int) $r->doctor_id]) && $this->doctorOrg[(int) $r->doctor_id] === $org) {
                $u = $this->doctorUser[(int) $r->doctor_id];
            } elseif ($r->created_by_user_id && isset($this->doctorsByOrg[$org][(int) $r->created_by_user_id])) {
                $u = (int) $r->created_by_user_id;
            }
            if ($u !== null) {
                $map[(int) $r->patient_id][$u] = $u;
            }
        }

        return array_map('array_values', $map);
    }

    /** @return array{0: ?string, 1: list<int>, 2: ?string} [regla, user_ids, motivo si no se resolvió] */
    private function resolve(int $patientId, int $org, ?int $creator, array $fromConsults): array
    {
        if ($fromConsults) {
            sort($fromConsults);

            return ['a_consultas', $fromConsults, null];
        }
        if ($creator === null) {
            return [null, [], 'sin_creador'];
        }
        if (isset($this->doctorsByOrg[$org][$creator])) {
            return ['b_creador_medico', [$creator], null];
        }
        if ($this->option('incluir-equipo')) {
            $principals = array_values(array_unique($this->principals[$org][$creator] ?? []));
            if (count($principals) === 1) {
                return ['c_equipo', $principals, null];
            }
            if (count($principals) > 1) {
                return [null, [], 'equipo_ambiguo'];
            }
        }

        return [null, [], 'creador_no_medico'];
    }
}
