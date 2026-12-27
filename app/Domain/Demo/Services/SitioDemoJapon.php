<?php

declare(strict_types=1);

namespace App\Domain\Demo\Services;

/**
 * ¿Esta instalación enseña las páginas de demostración de la edición de Japón? Único lugar que lee la marca
 * `demo_japon.sitio` (config/demo_japon.php). Apagada por omisión.
 */
final class SitioDemoJapon
{
    public const IDIOMAS = ['ja', 'en', 'es'];

    public function activo(): bool
    {
        return config('demo_japon.sitio') === true;
    }
}
