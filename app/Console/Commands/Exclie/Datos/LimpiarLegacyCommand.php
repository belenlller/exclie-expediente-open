<?php

namespace App\Console\Commands\Exclie\Datos;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Limpia marcadores "sin dato" heredados del legacy. ENSAYO por defecto; --apply escribe.
 *
 *  - Signos vitales de consultas: 0 o fuera de rango físico evidente → NULL (el legacy guardaba 0
 *    cuando no se capturaba; las gráficas y el IMC los toman como medición real).
 *  - patients.blood_type 'Desco' ("Desconocido" truncado por varchar(5)) y '' → NULL.
 *  - patients.birth_date 1969-12-31 (timestamp 0) → NULL, SOLO en importados (legacy_id no nulo).
 *  - Solo REPORTA (no cambia): fechas futuras, otras fechas sospechosas, consultas borradas sin
 *    motivo, consultas nativas sin doctor_id.
 *
 * Usa query builder por lotes (chunkById + UPDATE por ids): no dispara eventos ni Scout. Ninguna de
 * las columnas tocadas está en toSearchableArray (Patient/Consultation), así que Meilisearch no
 * necesita re-sincronizarse. No toca updated_at: es una corrección de representación, no una edición
 * clínica; la trazabilidad queda en el respaldo y en audit_logs.
 */
class LimpiarLegacyCommand extends Command
{
    protected $signature = 'exclie:datos:limpiar-legacy
        {--apply : Escribir los cambios (sin esto, solo ensayo)}
        {--solo=* : Limitar a: vitales, sangre, nacimiento}
        {--chunk=1000 : Filas por lote}
        {--dir= : Carpeta de salida (default storage/app/data-fixes/<fecha>/...)}';

    protected $description = 'Limpia ceros/valores imposibles de signos vitales, tipo de sangre "Desco" y fechas 1969-12-31 del legacy (ensayo por defecto)';

    /**
     * Rango físicamente posible por columna: fuera de [min, max] (o = 0) se considera "sin dato".
     * Calibrado contra PROD 2026-10-02 (p. ej. SpO2 36-37 = temperatura en la columna equivocada,
     * peso 500-999 kg, T.A. sistólica 10-20).
     */
    public const VITAL_RANGES = [
        'weight_kg' => [0.3, 400],
        'height_m' => [0.2, 2.5],
        'bmi' => [5, 150],
        'bp_systolic' => [40, 300],
        'bp_diastolic' => [20, 200],
        'pulse' => [20, 300],
        'respiratory_rate' => [4, 100],
        'temperature_c' => [25, 45],
        'oxygen_saturation' => [50, 100],
        'glucose_mg_dl' => [10, 1500],
    ];

    public const VALID_BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    private bool $apply = false;

    private int $chunk = 1000;

    private DataFixOutput $out;

    private array $report = [];

    public function handle(): int
    {
        $this->apply = (bool) $this->option('apply');
        $this->chunk = max(100, (int) $this->option('chunk'));
        $solo = $this->option('solo') ?: ['vitales', 'sangre', 'nacimiento'];
        $this->out = new DataFixOutput('limpiar-legacy', $this->apply, $this->option('dir'));

        $this->report = [
            'generado' => now()->toIso8601String(),
            'modo' => $this->apply ? 'APLICADO' : 'ENSAYO',
            'rangos' => self::VITAL_RANGES,
        ];
        $this->info(($this->apply ? 'APLICANDO' : 'ENSAYO (no escribe)').' — '.implode(', ', $solo));

        if (in_array('vitales', $solo, true)) {
            $this->vitals();
        }
        if (in_array('sangre', $solo, true)) {
            $this->bloodType();
        }
        if (in_array('nacimiento', $solo, true)) {
            $this->birthDates();
        }
        $this->reportOnly();

        if ($this->apply) {
            DataFixOutput::audit('data_fix.limpiar_legacy', null, null, [
                'comando' => 'exclie:datos:limpiar-legacy', 'carpeta' => $this->out->dir,
                'vitales' => $this->report['vitales'] ?? null,
                'sangre' => $this->report['sangre']['a_null'] ?? null,
                'nacimiento' => $this->report['nacimiento']['a_null'] ?? null,
            ]);
        }
        $path = $this->out->writeReport($this->report);
        $this->line("Reporte: $path");

        return self::SUCCESS;
    }

    private function vitals(): void
    {
        $columns = array_filter(self::VITAL_RANGES, fn ($c) => Schema::hasColumn('consultations', $c), ARRAY_FILTER_USE_KEY);
        $rows = [];
        foreach ($columns as $col => [$min, $max]) {
            $counts = ['cero' => 0, 'fuera_de_rango' => 0];
            $this->bad(DB::table('consultations'), $col, $min, $max)
                ->select(['id', $col])
                ->chunkById($this->chunk, function ($chunk) use ($col, &$counts) {
                    $ids = [];
                    foreach ($chunk as $r) {
                        (float) $r->{$col} == 0.0 ? $counts['cero']++ : $counts['fuera_de_rango']++;
                        if ($this->apply) {
                            $this->out->backup('consultations', (int) $r->id, $col, $r->{$col});
                            $ids[] = (int) $r->id;
                        }
                    }
                    if ($ids) {
                        DB::table('consultations')->whereIn('id', $ids)->update([$col => null]);
                    }
                });
            $this->report['vitales'][$col] = $counts;
            $rows[] = [$col, "<$min o >$max", $counts['cero'], $counts['fuera_de_rango']];
        }
        $this->table(['Columna', 'Rango válido', '= 0', 'Fuera de rango'], $rows);
    }

    private function bad($query, string $col, float $min, float $max)
    {
        return $query->where(fn ($q) => $q->where($col, '=', 0)->orWhere($col, '<', $min)->orWhere($col, '>', $max));
    }

    private function bloodType(): void
    {
        $toNull = ['Desco', ''];
        $counts = array_fill_keys(['Desco', '(vacío)'], 0);
        DB::table('patients')->whereIn('blood_type', $toNull)->select(['id', 'blood_type'])
            ->chunkById($this->chunk, function ($chunk) use (&$counts) {
                $ids = [];
                foreach ($chunk as $r) {
                    $counts[$r->blood_type === '' ? '(vacío)' : $r->blood_type]++;
                    if ($this->apply) {
                        $this->out->backup('patients', (int) $r->id, 'blood_type', $r->blood_type);
                        $ids[] = (int) $r->id;
                    }
                }
                if ($ids) {
                    DB::table('patients')->whereIn('id', $ids)->update(['blood_type' => null]);
                }
            });
        // Cualquier otro valor fuera del catálogo: solo se reporta.
        $otros = DB::table('patients')->whereNotNull('blood_type')->whereNotIn('blood_type', array_merge(self::VALID_BLOOD_TYPES, $toNull))
            ->selectRaw('blood_type, COUNT(*) n')->groupBy('blood_type')->pluck('n', 'blood_type')->all();
        $this->report['sangre'] = ['a_null' => $counts, 'otros_valores_no_validos_sin_cambiar' => $otros,
            'nota' => '"Desconocido" no cabe en varchar(5): se usa NULL (la UI ya lo muestra como sin dato).'];
        $this->line('Tipo de sangre → NULL: Desco='.$counts['Desco'].', vacío='.$counts['(vacío)']);
    }

    private function birthDates(): void
    {
        $n = 0;
        DB::table('patients')->where('birth_date', '1969-12-31')->whereNotNull('legacy_id')->select(['id', 'birth_date'])
            ->chunkById($this->chunk, function ($chunk) use (&$n) {
                $ids = [];
                foreach ($chunk as $r) {
                    $n++;
                    if ($this->apply) {
                        $this->out->backup('patients', (int) $r->id, 'birth_date', $r->birth_date);
                        $ids[] = (int) $r->id;
                    }
                }
                if ($ids) {
                    DB::table('patients')->whereIn('id', $ids)->update(['birth_date' => null]);
                }
            });
        $this->report['nacimiento']['a_null'] = ['1969-12-31_importados' => $n];
        $this->report['nacimiento']['1969-12-31_nativos_sin_cambiar'] = DB::table('patients')->where('birth_date', '1969-12-31')->whereNull('legacy_id')->count();
        $this->line("Fecha de nacimiento 1969-12-31 (importados) → NULL: $n");
    }

    /** Solo se reporta: conteos e ids, sin cambiar nada. */
    private function reportOnly(): void
    {
        $now = now();
        $ids = fn ($q) => $q->orderBy('id')->limit(500)->pluck('id')->map(fn ($v) => (int) $v)->all();

        $this->report['solo_reporte'] = [
            'pacientes_created_at_futuro' => $ids(DB::table('patients')->where('created_at', '>', $now)),
            'pacientes_nacimiento_futuro' => $ids(DB::table('patients')->where('birth_date', '>', $now->toDateString())),
            'pacientes_nacimiento_1970-01-01' => $ids(DB::table('patients')->where('birth_date', '1970-01-01')),
            'pacientes_nacimiento_antes_de_1900' => $ids(DB::table('patients')->where('birth_date', '<', '1900-01-01')),
            'consultas_consulted_at_futuro' => DB::table('consultations')->where('consulted_at', '>', $now->copy()->addDay())->count(),
            'consultas_created_at_futuro' => DB::table('consultations')->where('created_at', '>', $now)->count(),
            'consultas_nativas_sin_doctor_id' => $ids(DB::table('consultations')->whereNull('doctor_id')->whereNull('legacy_id')),
            'consultas_borradas_sin_motivo' => DB::table('consultations')->whereNotNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('deleted_reason')->orWhere('deleted_reason', ''))->count(),
            'nota_borradas_sin_motivo' => 'No se modifican (NOM-004): el motivo no puede inventarse a posteriori.',
        ];
        $r = $this->report['solo_reporte'];
        $this->table(['Solo reporte (no se cambia)', 'Cantidad'], [
            ['Pacientes con created_at futuro', count($r['pacientes_created_at_futuro'])],
            ['Pacientes con nacimiento futuro', count($r['pacientes_nacimiento_futuro'])],
            ['Pacientes con nacimiento 1970-01-01', count($r['pacientes_nacimiento_1970-01-01'])],
            ['Pacientes con nacimiento < 1900', count($r['pacientes_nacimiento_antes_de_1900'])],
            ['Consultas con fecha futura', $r['consultas_consulted_at_futuro']],
            ['Consultas nativas sin doctor_id', count($r['consultas_nativas_sin_doctor_id'])],
            ['Consultas borradas sin motivo', $r['consultas_borradas_sin_motivo']],
        ]);
    }
}
