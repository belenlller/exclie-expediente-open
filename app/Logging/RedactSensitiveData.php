<?php

namespace App\Logging;

use Illuminate\Log\Logger;

/**
 * "Tap" de Laravel que engancha {@see PhiRedactionProcessor} a un canal de log.
 *
 * Se referencia desde `config/logging.php` con la clave `tap` en los canales
 * que escriben a disco (single/daily/csp). Laravel invoca esta clase con el
 * `Illuminate\Log\Logger` del canal ya construido; empujamos el procesador al
 * `Logger` de Monolog subyacente para que redacte cada registro antes de que
 * lo formateen los handlers.
 *
 * Control SGSI ISO/IEC 27001 A.8.11/A.8.12 (ver PhiRedactionProcessor).
 */
class RedactSensitiveData
{
    public function __invoke(Logger $logger): void
    {
        $logger->getLogger()->pushProcessor(new PhiRedactionProcessor());
    }
}
