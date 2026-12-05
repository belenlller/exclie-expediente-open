<?php

namespace App\Console;

use App\Console\Commands\ImportPostalCodesCommand;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array<int, class-string>
     */
    protected $commands = [
        ImportPostalCodesCommand::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * ⚠️ Esta clase NO está registrada en el skeleton nuevo (bootstrap/app.php):
     * lo que se ponga aquí NO corre. Los comandos programados van en
     * routes/console.php (ver el schedule de exclie:demo:reset ahí).
     */
    protected function schedule($schedule): void
    {
        //
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
