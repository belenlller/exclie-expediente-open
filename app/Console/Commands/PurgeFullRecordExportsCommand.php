<?php

namespace App\Console\Commands;

use App\Domain\Privacy\Actions\PurgeFullRecordExportsAction;
use Illuminate\Console\Command;

/** Borra del servidor las copias completas caducadas, las atoradas y los restos sin copia viva. */
class PurgeFullRecordExportsCommand extends Command
{
    protected $signature = 'exclie:copia-completa:purgar';

    protected $description = '«Mi copia»: borra paquetes caducados, copias atoradas y carpetas huérfanas (deja la bitácora)';

    public function handle(PurgeFullRecordExportsAction $action): int
    {
        $result = $action->execute();
        $this->info("Caducadas: {$result['caducadas']} · atoradas: {$result['atoradas']} · carpetas huérfanas: {$result['huerfanas']}");

        return self::SUCCESS;
    }
}
