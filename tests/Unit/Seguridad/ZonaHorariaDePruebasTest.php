<?php

namespace Tests\Unit\Seguridad;

use Tests\TestCase;

/**
 * SGSI A.8.31/A.8.29: la suite corre en UTC sin importar el .env ni la hora.
 *
 * La app guarda fechas en UTC y cada organización aplica su propia zona
 * (orgTimezone(), orgTodayRangeUtc()). Si el .env del entorno de pruebas trae
 * una zona local (como .env.example, America/Chihuahua), las pruebas que crean
 * datos con now() y los buscan en el «hoy» de la organización fallan cuando la
 * suite corre de madrugada: rojo falso que tapa regresiones reales.
 * phpunit.xml fija APP_TIMEZONE=UTC con force="true".
 */
final class ZonaHorariaDePruebasTest extends TestCase
{
    public function test_la_app_corre_en_utc_durante_las_pruebas(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('UTC', date_default_timezone_get());
        $this->assertSame('UTC', now()->getTimezone()->getName());
    }
}
