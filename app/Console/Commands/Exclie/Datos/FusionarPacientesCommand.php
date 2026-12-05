<?php

namespace App\Console\Commands\Exclie\Datos;

use App\Domain\Identity\Services\PatientDuplicateDetector;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fusiona un paciente duplicado en el sobreviviente. ENSAYO por defecto; --apply escribe.
 *
 *  1. Descubre en el esquema toda columna que apunte a patients (columnas `patient_id` + FKs hacia
 *     patients con otro nombre, p. ej. archivos_medicos.paciente_id) y cuenta las filas a mover.
 *  2. Mueve las filas al sobreviviente. Si un índice único lo impide (doctor_patient,
 *     user_pinned_patients, patient_ai_consents…) la fila no se duplica: en doctor_patient se
 *     conserva la del sobreviviente con el rol más fuerte; en las demás se queda en el duplicado
 *     y se reporta.
 *  3. Completa en el sobreviviente los campos vacíos que el duplicado sí tiene (CURP y cuenta de
 *     portal se mueven: se quitan del duplicado para no violar únicos).
 *  4. Soft delete del duplicado con deleted_reason y merged_into_patient_id. Bitácoras (audit_logs,
 *     patient_access_logs, patient_record_views) NO se mueven: son historia de lo que pasó con ese expediente.
 *  5. audit_logs (patient.merged / patient.merged_away) + respaldo en storage/app/data-fixes/.
 * Todo en una transacción (attempts: 3). Scout se actualiza después del commit (encolado).
 */
class FusionarPacientesCommand extends Command
{
    protected $signature = 'exclie:datos:fusionar-pacientes
        {sobreviviente : id del paciente que se conserva}
        {duplicado : id del paciente que se fusiona y se da de baja}
        {--apply : Escribir (sin esto, solo ensayo)}
        {--motivo= : Motivo (va en deleted_reason y audit_logs)}
        {--dir= : Carpeta de salida}';

    protected $description = 'Fusiona un paciente duplicado en otro: mueve filas relacionadas, completa campos y da de baja el duplicado (ensayo por defecto)';

    /** Tablas de bitácora: no se reescribe la historia (patient_record_views además lleva cadena de huellas). */
    private const NEVER_MOVE = ['audit_logs', 'patient_access_logs', 'mcp_audit_logs', 'patient_record_views'];

    /** Columnas de patients que nunca se copian del duplicado. */
    private const NO_FILL = ['id', 'legacy_id', 'fhir_id', 'fhir_synced_at', 'organization_id', 'public_id', 'created_by_user_id',
        'created_at', 'updated_at', 'deleted_at', 'deleted_reason', 'merged_into_patient_id', 'sex', 'is_multiple_birth',
        'nationality', 'preferred_language', 'curp_verified_at'];

    /** Columnas únicas (o de identidad) que se MUEVEN: se quitan del duplicado. */
    private const MOVE_UNIQUE = ['curp', 'user_id'];

    private const ROLE_RANK = ['guest' => 1, 'consultant' => 2, 'owner' => 3];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $sid = (int) $this->argument('sobreviviente');
        $did = (int) $this->argument('duplicado');
        $survivor = DB::table('patients')->where('id', $sid)->first();
        $dup = DB::table('patients')->where('id', $did)->first();

        if (! $survivor || ! $dup || $sid === $did) {
            $this->error('Indica dos pacientes distintos que existan.');

            return self::FAILURE;
        }
        if ((int) $survivor->organization_id !== (int) $dup->organization_id) {
            $this->error('Los pacientes son de organizaciones distintas: no se fusionan.');

            return self::FAILURE;
        }
        if ($survivor->deleted_at !== null) {
            $this->error('El sobreviviente está dado de baja.');

            return self::FAILURE;
        }
        if ($dup->deleted_at !== null) {
            if ((int) ($dup->merged_into_patient_id ?? 0) === $sid) {
                $this->info("El paciente $did ya estaba fusionado en $sid: nada que hacer.");

                return self::SUCCESS;
            }
            $this->error('El duplicado ya está dado de baja (no por esta fusión).');

            return self::FAILURE;
        }

        $out = new DataFixOutput("fusionar-$sid-$did", $apply, $this->option('dir'));
        $motivo = $this->option('motivo') ?: "Fusionado en el paciente $sid (duplicado)";
        $targets = $this->targets();

        $result = null;
        $run = function () use ($sid, $did, $targets, $apply, $motivo, $survivor, $dup, &$result) {
            $backup = [];
            $tables = [];
            $movedConsultations = [];
            foreach ($targets as [$table, $col, $uniques, $pk]) {
                $stats = ['columna' => $col, 'filas' => 0, 'movidas' => 0, 'fusionadas' => 0, 'conflicto_sin_mover' => []];
                $stats['filas'] = DB::table($table)->where($col, $did)->count();
                if ($stats['filas'] === 0) {
                    continue;
                }
                if ($uniques === []) {
                    $ids = $pk ? DB::table($table)->where($col, $did)->pluck($pk)->all() : [];
                    if ($apply) {
                        DB::table($table)->where($col, $did)->update([$col => $sid]);
                        $backup[] = ['t' => $table, 'c' => $col, 'pk' => $pk, 'ids' => $ids, 'de' => $did, 'a' => $sid];
                    }
                    $stats['movidas'] = $stats['filas'];
                    if ($table === 'consultations' && $col === 'patient_id') {
                        $movedConsultations = $ids;
                    }
                } else {
                    foreach (DB::table($table)->where($col, $did)->get() as $row) {
                        $conflict = $this->conflict($table, $col, $uniques, $row, $sid);
                        if ($conflict === null) {
                            if ($apply) {
                                $this->rowQuery($table, $pk, $row)->update([$col => $sid]);
                                $backup[] = ['t' => $table, 'c' => $col, 'pk' => $pk, 'ids' => [$pk ? $row->{$pk} : null], 'de' => $did, 'a' => $sid];
                            }
                            $stats['movidas']++;
                        } elseif ($table === 'doctor_patient') {
                            $this->mergePivot($conflict, $row, $apply, $backup);
                            $stats['fusionadas']++;
                        } else {
                            $stats['conflicto_sin_mover'][] = $pk ? $row->{$pk} : null;
                        }
                    }
                }
                $tables["$table.$col"] = $stats;
            }

            // Campos vacíos del sobreviviente que el duplicado sí tiene.
            $fill = [];
            foreach (Schema::getColumnListing('patients') as $c) {
                if (in_array($c, self::NO_FILL, true)) {
                    continue;
                }
                if ($this->isEmpty($c, $survivor->{$c} ?? null) && ! $this->isEmpty($c, $dup->{$c} ?? null)) {
                    $fill[$c] = $dup->{$c};
                }
            }
            if (isset($fill['curp']) && ! empty($dup->curp_verified_at)) {
                $fill['curp_verified_at'] = $dup->curp_verified_at;
            }
            if ($apply) {
                $clear = array_intersect_key($fill, array_flip(self::MOVE_UNIQUE));
                foreach (array_keys($clear) as $c) {
                    $backup[] = ['t' => 'patients', 'id' => $did, 'c' => $c, 'v' => $dup->{$c}];
                }
                if ($clear) {
                    DB::table('patients')->where('id', $did)->update(array_map(fn () => null, $clear));
                }
                foreach (array_keys($fill) as $c) {
                    $backup[] = ['t' => 'patients', 'id' => $sid, 'c' => $c, 'v' => $survivor->{$c} ?? null];
                }
                if ($fill) {
                    DB::table('patients')->where('id', $sid)->update($fill + ['updated_at' => now()]);
                }
                DB::table('patients')->where('id', $did)->update([
                    'deleted_at' => now(), 'deleted_reason' => $motivo, 'merged_into_patient_id' => $sid, 'updated_at' => now(),
                ]);
                $context = ['sobreviviente' => $sid, 'duplicado' => $did, 'motivo' => $motivo, 'tablas' => $tables, 'campos_completados' => array_keys($fill)];
                DataFixOutput::audit('patient.merged', 'App\\Models\\Patient', $sid, $context, (int) $survivor->organization_id);
                DataFixOutput::audit('patient.merged_away', 'App\\Models\\Patient', $did, $context, (int) $survivor->organization_id);
            }
            $result = compact('backup', 'tables', 'fill', 'movedConsultations');
        };
        $apply ? DB::transaction($run, attempts: 3) : $run();

        foreach ($result['backup'] as $b) {
            $out->backupRow($b['t'], $b);
        }
        if ($apply) {
            $this->syncSearch($sid, $did, $result['movedConsultations']);
        }

        $nameKey = fn ($p) => PatientDuplicateDetector::nameKey($p->first_name, $p->paternal_last_name, $p->maternal_last_name, $p->birth_date);
        $report = [
            'generado' => now()->toIso8601String(),
            'modo' => $apply ? 'APLICADO' : 'ENSAYO',
            'sobreviviente' => $sid,
            'duplicado' => $did,
            'misma_clave_nombre_fecha' => $nameKey($survivor) !== null && $nameKey($survivor) === $nameKey($dup),
            'tablas' => $result['tables'],
            'campos_a_completar' => array_keys($result['fill']),
            'no_se_mueven' => self::NEVER_MOVE,
        ];
        $rows = [];
        foreach ($result['tables'] as $t => $s) {
            $rows[] = [$t, $s['filas'], $s['movidas'], $s['fusionadas'], count($s['conflicto_sin_mover'])];
        }
        $this->table(['Tabla.columna', 'Filas del duplicado', $apply ? 'Movidas' : 'Se moverían', 'Fusionadas', 'Conflicto (se quedan)'], $rows);
        $this->line('Campos que se completan en el sobreviviente: '.($report['campos_a_completar'] ? implode(', ', $report['campos_a_completar']) : 'ninguno'));
        if (! $report['misma_clave_nombre_fecha']) {
            $this->warn('Atención: nombre + fecha de nacimiento NO coinciden; confirma que es el mismo paciente.');
        }
        $this->line('Reporte: '.$out->writeReport($report));

        return self::SUCCESS;
    }

    /** @return list<array{0: string, 1: string, 2: list<list<string>>, 3: ?string}> [tabla, columna, únicos que la incluyen, pk simple] */
    private function targets(): array
    {
        $db = DB::getDatabaseName();
        $cols = DB::table('information_schema.COLUMNS as c')
            ->join('information_schema.TABLES as t', fn ($j) => $j->on('t.TABLE_SCHEMA', '=', 'c.TABLE_SCHEMA')->on('t.TABLE_NAME', '=', 'c.TABLE_NAME'))
            ->where('c.TABLE_SCHEMA', $db)->where('t.TABLE_TYPE', 'BASE TABLE')->where('c.COLUMN_NAME', 'patient_id')
            ->where('c.TABLE_NAME', '<>', 'patients')
            ->get(['c.TABLE_NAME as tbl', 'c.COLUMN_NAME as col'])->map(fn ($r) => [$r->tbl, $r->col])->all();
        $fks = DB::table('information_schema.KEY_COLUMN_USAGE')->where('TABLE_SCHEMA', $db)->where('REFERENCED_TABLE_NAME', 'patients')
            ->where('TABLE_NAME', '<>', 'patients')
            ->get(['TABLE_NAME as tbl', 'COLUMN_NAME as col'])->map(fn ($r) => [$r->tbl, $r->col])->all();

        $pairs = [];
        foreach (array_merge($cols, $fks) as [$t, $c]) {
            if (! in_array($t, self::NEVER_MOVE, true)) {
                $pairs["$t.$c"] = [$t, $c];
            }
        }
        ksort($pairs);

        $out = [];
        foreach ($pairs as [$t, $c]) {
            $idx = DB::table('information_schema.STATISTICS')->where('TABLE_SCHEMA', $db)->where('TABLE_NAME', $t)->where('NON_UNIQUE', 0)
                ->orderBy('INDEX_NAME')->orderBy('SEQ_IN_INDEX')->get(['INDEX_NAME', 'COLUMN_NAME'])->groupBy('INDEX_NAME')
                ->map(fn ($g) => $g->pluck('COLUMN_NAME')->all());
            $pk = $idx->get('PRIMARY');
            $uniques = $idx->except('PRIMARY')->filter(fn ($cols) => in_array($c, $cols, true))->values()->all();
            $out[] = [$t, $c, $uniques, ($pk && count($pk) === 1) ? $pk[0] : null];
        }

        return $out;
    }

    /** Fila del sobreviviente que choca con $row en algún índice único, o null. */
    private function conflict(string $table, string $col, array $uniques, object $row, int $sid): ?object
    {
        foreach ($uniques as $cols) {
            $q = DB::table($table)->where($col, $sid);
            foreach ($cols as $c) {
                if ($c !== $col) {
                    $row->{$c} === null ? $q->whereNull($c) : $q->where($c, $row->{$c});
                }
            }
            if ($hit = $q->first()) {
                return $hit;
            }
        }

        return null;
    }

    private function rowQuery(string $table, ?string $pk, object $row)
    {
        $q = DB::table($table);
        if ($pk) {
            return $q->where($pk, $row->{$pk});
        }
        foreach ((array) $row as $c => $v) {
            $v === null ? $q->whereNull($c) : $q->where($c, $v);
        }

        return $q;
    }

    /** doctor_patient: el sobreviviente conserva su fila con el rol más fuerte y sin caducidad si alguna no la tenía. */
    private function mergePivot(object $survivorRow, object $dupRow, bool $apply, array &$backup): void
    {
        $changes = [];
        if ((self::ROLE_RANK[$dupRow->role] ?? 0) > (self::ROLE_RANK[$survivorRow->role] ?? 0)) {
            $changes['role'] = $dupRow->role;
        }
        if ($survivorRow->access_expires_at !== null && $dupRow->access_expires_at === null) {
            $changes['access_expires_at'] = null;
        }
        if ($apply && $changes) {
            $backup[] = ['t' => 'doctor_patient', 'id' => $survivorRow->id, 'antes' => array_intersect_key((array) $survivorRow, $changes)];
            DB::table('doctor_patient')->where('id', $survivorRow->id)->update($changes + ['updated_at' => now()]);
        }
    }

    private function isEmpty(string $col, mixed $v): bool
    {
        if ($v === null || (is_string($v) && trim($v) === '')) {
            return true;
        }
        if ($col === 'birth_date') {
            return PatientDuplicateDetector::usableBirthDate($v) === null;
        }
        if ($col === 'blood_type') {
            return ! in_array($v, LimpiarLegacyCommand::VALID_BLOOD_TYPES, true);
        }

        return false;
    }

    private function syncSearch(int $sid, int $did, array $consultationIds): void
    {
        try {
            Patient::withoutGlobalScopes()->find($did)?->unsearchable();
            Patient::withoutGlobalScopes()->find($sid)?->searchable();
            if ($consultationIds) {
                Consultation::withoutGlobalScopes()->whereIn('id', $consultationIds)->searchable();
            }
        } catch (\Throwable $e) {
            $this->warn('Scout/Meilisearch no se actualizó ('.$e->getMessage().'): re-sincroniza con scout:import si hace falta.');
        }
    }
}
