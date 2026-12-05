<?php

namespace App\Console\Commands\Exclie\Datos;

use App\Domain\Identity\Services\PatientDuplicateDetector;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reporte de probables pacientes duplicados para administradores (solo lectura).
 * Agrupa por nombre + apellidos + fecha de nacimiento normalizados, y por CURP; ignora fechas basura.
 * Con --usuario solo considera los pacientes que ese usuario puede ver (Patient::visibleTo).
 * El reporte lleva solo ids (y un hash de la clave), nunca nombres.
 */
class DuplicadosCommand extends Command
{
    protected $signature = 'exclie:datos:duplicados
        {--org= : Organización (default: todas)}
        {--usuario= : Limitar a lo que ve este usuario (id)}
        {--dir= : Carpeta de salida}';

    protected $description = 'Reporte de probables pacientes duplicados por organización (solo lectura, ids)';

    public function handle(PatientDuplicateDetector $detector): int
    {
        $user = null;
        if ($this->option('usuario')) {
            $user = User::find((int) $this->option('usuario'));
            if (! $user) {
                $this->error('Usuario no encontrado.');

                return self::FAILURE;
            }
        }
        $orgs = $this->option('org') ? [(int) $this->option('org')]
            : ($user ? [(int) $user->current_organization_id] : DB::table('patients')->distinct()->orderBy('organization_id')->pluck('organization_id')->map(fn ($v) => (int) $v)->all());

        $out = new DataFixOutput('duplicados', false, $this->option('dir'));
        $report = ['generado' => now()->toIso8601String(), 'usuario' => $user?->id, 'organizaciones' => []];
        $rows = [];
        foreach ($orgs as $org) {
            $res = $detector->groups($org, $user);
            $grupos = $res['grupos'];
            $sizes = [];
            foreach ($grupos as $g) {
                $n = count($g['ids']);
                $bucket = $n >= 5 ? '5+' : (string) $n;
                $sizes[$bucket] = ($sizes[$bucket] ?? 0) + 1;
            }
            ksort($sizes);
            $summary = [
                'grupos' => count($grupos),
                'pacientes_en_grupos' => array_sum(array_map(fn ($g) => count($g['ids']), $grupos)),
                'grupos_por_tamano' => $sizes,
                'grupos_por_curp' => count(array_filter($grupos, fn ($g) => $g['criterio'] === 'curp')),
                'grupos_mixtos_nativo_legacy' => count(array_filter($grupos, fn ($g) => $g['legacy'] > 0 && $g['nativos'] > 0)),
                'grupos_solo_nativos' => count(array_filter($grupos, fn ($g) => $g['legacy'] === 0)),
                'excluidos_por_fecha_basura' => $res['excluidos_fecha_basura'],
            ];
            $report['organizaciones'][$org] = $summary + ['detalle' => $grupos];
            $rows[] = [$org, $summary['grupos'], $summary['pacientes_en_grupos'], $summary['grupos_mixtos_nativo_legacy'], $summary['excluidos_por_fecha_basura']];
        }
        $this->table(['Org', 'Grupos', 'Pacientes', 'Mixtos nativo/legacy', 'Excluidos (fecha basura)'], $rows);
        $this->line('Reporte: '.$out->writeReport($report));
        $this->line('Para fusionar un par: php artisan exclie:datos:fusionar-pacientes {sobreviviente} {duplicado} (ensayo primero).');

        return self::SUCCESS;
    }
}
