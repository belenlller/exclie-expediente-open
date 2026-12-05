<?php

declare(strict_types=1);

namespace App\Console\Commands\Exclie\Demo;

use App\Domain\Demo\Actions\ResetDemoEnvironmentAction;
use Illuminate\Console\Command;

/**
 * Reset diario de la cuenta demo. Programado a las 8:00 am (tz demo) en
 * Console\Kernel; también invocable a mano. Default dry-run: escribir
 * requiere --commit (mismo contrato que exclie:migrate-doctor-from-legacy).
 */
class DemoResetCommand extends Command
{
    protected $signature = 'exclie:demo:reset
        {--dry-run : Simular sin escribir (default)}
        {--commit : Ejecutar de verdad (wipe + reseed + wallet)}';

    protected $description = 'Borra y regenera los datos dummy de la cuenta demo y restaura sus créditos diarios';

    public function handle(ResetDemoEnvironmentAction $action): int
    {
        if (! config('demo.enabled')) {
            $this->warn('La cuenta demo está desactivada (DEMO_ENABLED=false). Nada que hacer.');

            return self::SUCCESS;
        }

        $dryRun = ! $this->option('commit');

        if ($dryRun) {
            $this->info('DRY-RUN — nada se escribe. Usa --commit para ejecutar.');
        }

        $start = microtime(true);
        $report = $action->execute(dryRun: $dryRun);

        if ($report === null) {
            $this->warn('Reset omitido: otro reset está en curso (lock activo).');

            return self::SUCCESS;
        }

        $this->table(
            ['Métrica', 'Valor'],
            collect($report->toArray())->map(fn ($v, $k) => [$k, is_bool($v) ? ($v ? 'sí' : 'no') : $v])->values()->all(),
        );

        $this->info(sprintf('Completado en %.1f s.', microtime(true) - $start));

        return self::SUCCESS;
    }
}
