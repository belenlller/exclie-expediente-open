<?php

namespace App\Console\Commands\Exclie;

use App\Domain\Privacy\Actions\SummarizeCspReportsAction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * SGSI A.8.16: resumen de violaciones CSP de los últimos N días, sin IPs.
 * Sale con código 1 y deja un aviso en la bitácora general si el total pasa
 * de `--umbral`, para que un cron o un vigía pueda alertar.
 */
class CspReportSummaryCommand extends Command
{
    protected $signature = 'exclie:seguridad:csp-resumen
        {--dias=7 : Días hacia atrás, contando hoy}
        {--umbral= : Si el total de reportes pasa de este número, avisa y sale con código 1}
        {--json : Imprime el resumen como JSON}
        {--ruta= : Carpeta de bitácoras (por omisión storage/logs)}';

    protected $description = 'Resume las violaciones CSP (canal csp) por directiva y origen bloqueado, sin IPs (SGSI A.8.16).';

    public function handle(SummarizeCspReportsAction $action): int
    {
        $days = (int) $this->option('dias');
        if ($days < 1) {
            $this->error('--dias debe ser 1 o más.');

            return self::INVALID;
        }

        $threshold = $this->option('umbral');
        if ($threshold !== null && ! ctype_digit((string) $threshold)) {
            $this->error('--umbral debe ser un entero de 0 o más.');

            return self::INVALID;
        }

        $directory = (string) ($this->option('ruta') ?: storage_path('logs'));
        $summary = $action->execute($directory, $days);

        if ($this->option('json')) {
            $this->line(json_encode($summary, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            $this->info(sprintf(
                'Violaciones CSP del %s al %s: %d reportes en %d archivo(s)%s.',
                $summary['desde'],
                $summary['hasta'],
                $summary['total'],
                $summary['archivos'],
                $summary['ilegibles'] > 0 ? ", {$summary['ilegibles']} línea(s) ilegible(s)" : ''
            ));

            if ($summary['grupos'] !== []) {
                $this->table(
                    ['Directiva', 'Origen bloqueado', 'Documento', 'Reportes'],
                    array_map(fn (array $g) => [$g['directive'], $g['blocked_uri'], $g['document_uri'], $g['reportes']], $summary['grupos'])
                );
            }
        }

        if ($threshold !== null && $summary['total'] > (int) $threshold) {
            Log::warning('CSP: violaciones sobre el umbral', [
                'total' => $summary['total'],
                'umbral' => (int) $threshold,
                'dias' => $days,
                'grupos' => count($summary['grupos']),
            ]);
            $this->warn("Total {$summary['total']} sobre el umbral {$threshold}.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
