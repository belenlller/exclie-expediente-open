<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Clinical\Actions\RequestDataExportAction;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Dispara un respaldo desde consola — para pruebas y para asistir a un médico por soporte.
 * Pasa por la MISMA Action que la ruta HTTP: mismo cooldown, misma bitácora, mismo flujo.
 */
class DataExportRunCommand extends Command
{
    protected $signature = 'exclie:data-export {email : Email del médico titular}';

    protected $description = 'Genera el respaldo completo del expediente de un médico (encola la cadena de jobs)';

    public function handle(RequestDataExportAction $action): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if ($user === null) {
            $this->error('No existe un usuario con ese email.');

            return self::FAILURE;
        }

        $export = $action->execute($user, ip: 'console', userAgent: 'artisan exclie:data-export');

        $this->info("Exportación {$export->uuid} encolada en la cola '".config('data-export.queue')."'.");
        $this->line('Procesar con: php artisan queue:work database --queue='.config('data-export.queue').' --stop-when-empty');

        return self::SUCCESS;
    }
}
