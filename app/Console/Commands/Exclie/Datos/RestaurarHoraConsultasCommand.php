<?php

namespace App\Console\Commands\Exclie\Datos;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Models\AuditLog;
use App\Models\ConsultationVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Restaura la hora de consultas que el bug de Editar recorrió −6 h por cada edición
 * (2026-06 → 2026-10-14: Edit.vue convertía consulted_at a la zona del navegador y lo guardaba así).
 *
 * Fuente de verdad: consulted_at del PRIMER snapshot de consultation_versions (estado previo a la
 * primera edición). Solo se restaura cuando la diferencia actual − original es un múltiplo exacto
 * de −6 h (huella del bug); cualquier otra diferencia se reporta y no se toca (pudo ser un cambio
 * hecho a propósito por el médico).
 *
 * Al aplicar, por consulta: snapshot nuevo en consultation_versions con el valor previo, update de
 * consulted_at (query builder, sin eventos) y fila en audit_logs (consultation.time_restored).
 * Respaldo en CSV (DataFixOutput) para revertir. ENSAYO por defecto; --apply escribe.
 */
class RestaurarHoraConsultasCommand extends Command
{
    public const SHIFT_MINUTES = 360;

    protected $signature = 'exclie:datos:restaurar-hora-consultas
        {--apply : Escribir (sin esto, solo ensayo)}
        {--dir= : Carpeta de salida}';

    protected $description = 'Restaura consulted_at recorrido por el bug de Editar (múltiplos exactos de −6 h)';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $out = new DataFixOutput('restaurar-hora-consultas', $apply, $this->option('dir'));

        $report = [
            'generado' => now()->toIso8601String(),
            'modo' => $apply ? 'APLICADO' : 'ENSAYO',
            'con_versiones' => 0, 'sin_cambio' => 0, 'restaurables' => 0, 'por_horas' => [],
            'otras_diferencias' => [], 'por_medico' => [], 'ids' => [],
        ];

        $firstVersions = DB::table('consultation_versions as v')
            ->whereRaw('v.id = (SELECT MIN(v2.id) FROM consultation_versions v2 WHERE v2.consultation_id = v.consultation_id)')
            ->pluck('v.snapshot', 'v.consultation_id');

        $rows = DB::table('consultations')
            ->whereIn('id', $firstVersions->keys())
            ->whereNull('deleted_at')
            ->get(['id', 'organization_id', 'consulted_at', 'created_by_user_id']);

        foreach ($rows as $c) {
            $report['con_versiones']++;
            $snap = json_decode((string) $firstVersions[$c->id], true);
            $original = $this->wallClock($snap['consulted_at'] ?? null);
            $current = $this->wallClock($c->consulted_at);
            if (! $original || ! $current) {
                continue;
            }

            // A minuto cerrado: el formulario guarda HH:mm, así que un original con segundos
            // (22:56:47) quedaba como 16:56:00 tras el bug (−361 min si se comparan segundos).
            $diff = intdiv($current->getTimestamp(), 60) - intdiv($original->getTimestamp(), 60);
            if ($diff === 0) {
                $report['sin_cambio']++;

                continue;
            }
            if ($diff > 0 || $diff % self::SHIFT_MINUTES !== 0) {
                $report['otras_diferencias'][] = ['id' => $c->id, 'actual' => $current->format('Y-m-d H:i:s'), 'original' => $original->format('Y-m-d H:i:s'), 'minutos' => $diff];

                continue;
            }

            $report['restaurables']++;
            $hours = (string) ($diff / 60);
            $report['por_horas'][$hours] = ($report['por_horas'][$hours] ?? 0) + 1;
            $report['por_medico'][(string) $c->created_by_user_id] = ($report['por_medico'][(string) $c->created_by_user_id] ?? 0) + 1;
            $report['ids'][] = $c->id;

            if (! $apply) {
                continue;
            }

            $newValue = $original->format('Y-m-d H:i:s');
            DB::transaction(function () use ($c, $newValue, $out, $diff) {
                $row = (array) DB::table('consultations')->where('id', $c->id)->lockForUpdate()->first();
                $version = (int) DB::table('consultation_versions')->where('consultation_id', $c->id)->max('version') + 1;
                // Mismo orden de candados que la edición web: primero la consulta (arriba, lockForUpdate), luego la
                // versión y la bitácora, que solo se insertan aquí y se sellan después del commit (CadenaDeHuellas).
                CadenaDeHuellas::agregar(new ConsultationVersion([
                    'consultation_id' => $c->id,
                    'version' => $version,
                    'snapshot' => $row,
                    'edited_by_user_id' => null,
                    'edit_reason' => 'Restauración automática de la hora de consulta (bug de Editar que la recorría −6 h por edición)',
                    'ip_address' => null,
                    'user_agent' => 'artisan exclie:datos:restaurar-hora-consultas',
                ]), (int) $c->organization_id);
                DB::table('consultations')->where('id', $c->id)->update(['consulted_at' => $newValue]);
                CadenaDeHuellas::agregar(new AuditLog([
                    'organization_id' => $c->organization_id,
                    'actor_user_id' => null,
                    'action' => 'consultation.time_restored',
                    'entity_type' => 'App\\Models\\Consultation',
                    'entity_id' => $c->id,
                    'ip_address' => null,
                    'user_agent' => 'artisan',
                    'context' => ['de' => $row['consulted_at'], 'a' => $newValue, 'minutos' => -$diff, 'comando' => 'exclie:datos:restaurar-hora-consultas'],
                ]), (int) $c->organization_id);
                $out->backup('consultations', $c->id, 'consulted_at', $row['consulted_at']);
            }, attempts: 3);
        }

        $this->table(['Concepto', 'Consultas'], [
            ['Con versiones', $report['con_versiones']],
            ['Sin cambio de hora', $report['sin_cambio']],
            ['Restaurables (múltiplo exacto de −6 h)', $report['restaurables']],
            ['Otras diferencias (no se tocan)', count($report['otras_diferencias'])],
        ]);
        foreach ($report['por_horas'] as $h => $n) {
            $this->line("  recorridas {$h} h: {$n}");
        }
        $path = $out->writeReport($report);
        $this->info(($apply ? 'APLICADO' : 'ENSAYO').". Reporte: {$path}");

        return self::SUCCESS;
    }

    /** consulted_at como hora de pared (ignora la zona del texto: el bug guardaba ...Z). */
    private function wallClock(?string $value): ?\DateTimeImmutable
    {
        if (! $value || ! preg_match('/^(\d{4}-\d{2}-\d{2})[T ](\d{2}:\d{2}(?::\d{2})?)/', $value, $m)) {
            return null;
        }

        return new \DateTimeImmutable($m[1].' '.$m[2], new \DateTimeZone('UTC'));
    }
}
