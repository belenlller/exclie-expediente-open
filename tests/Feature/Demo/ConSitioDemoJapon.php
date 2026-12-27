<?php

declare(strict_types=1);

namespace Tests\Feature\Demo;

/** Enciende en una prueba las páginas de demostración de la edición de Japón (config/demo_japon.php). */
trait ConSitioDemoJapon
{
    protected function encenderSitioDemo(bool $encendido = true): void
    {
        config(['demo_japon.sitio' => $encendido]);
    }
}
