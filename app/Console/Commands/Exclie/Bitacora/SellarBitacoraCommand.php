<?php

namespace App\Console\Commands\Exclie\Bitacora;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use Illuminate\Console\Command;

/**
 * Sella lo pendiente de la bitácora (cada minuto, routes/console.php): lo que una petición no alcanzó a sellar porque
 * otro proceso tenía la cadena de su establecimiento, lo que falló al sellar después del commit y lo que escribió el
 * código anterior durante un despliegue. Espera el candado de cada cadena, pero cada sello es una transacción corta.
 * No sella renglones con más de 15 minutos de antigüedad ni fechados en el futuro (CadenaDeHuellas::SELLAR_HASTA_MINUTOS):
 * se quedan pendientes y la verificación los marca.
 */
class SellarBitacoraCommand extends Command
{
    protected $signature = 'exclie:bitacora:sellar';

    protected $description = 'Sella los renglones pendientes de la cadena de huellas de la bitácora';

    public function handle(): int
    {
        foreach (CadenaDeHuellas::sellarTodo() as $tabla => $n) {
            if ($n > 0) {
                $this->line("{$tabla}: {$n} sellados");
            }
        }

        return self::SUCCESS;
    }
}
