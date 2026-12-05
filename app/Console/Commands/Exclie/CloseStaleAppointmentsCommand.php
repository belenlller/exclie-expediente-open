<?php

namespace App\Console\Commands\Exclie;

use App\Domain\Scheduling\Actions\CloseStaleAppointmentsAction;
use Illuminate\Console\Command;

class CloseStaleAppointmentsCommand extends Command
{
    protected $signature = 'exclie:appointments:close-stale
        {--dry-run : Solo contar, no modificar}
        {--include-legacy : Incluir citas importadas de v1 (legacy_id); por default se excluyen}';

    protected $description = 'Cierra citas abiertas con más de 1 día de antigüedad: finished si hubo consulta/llegada, no_show si no. No envía mensajes.';

    public function handle(CloseStaleAppointmentsAction $action): int
    {
        $counts = $action->execute(now(), (bool) $this->option('include-legacy'), (bool) $this->option('dry-run'));

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '').'Cierre de citas: '.json_encode($counts));

        return self::SUCCESS;
    }
}
