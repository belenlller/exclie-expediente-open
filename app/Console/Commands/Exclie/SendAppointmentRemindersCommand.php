<?php

namespace App\Console\Commands\Exclie;

use App\Domain\Scheduling\Actions\SendAppointmentRemindersAction;
use Illuminate\Console\Command;

class SendAppointmentRemindersCommand extends Command
{
    protected $signature = 'exclie:appointments:send-reminders {--dry-run : Solo contar, no enviar ni marcar}';

    protected $description = 'Envía por correo el recordatorio ~24 h antes de cada cita (idempotente, respeta opt-out y horario hábil de la organización).';

    public function handle(SendAppointmentRemindersAction $action): int
    {
        $counts = $action->execute(now(), (bool) $this->option('dry-run'));

        $this->info(($this->option('dry-run') ? '[dry-run] ' : '').'Recordatorios de cita: '.json_encode($counts));

        return self::SUCCESS;
    }
}
