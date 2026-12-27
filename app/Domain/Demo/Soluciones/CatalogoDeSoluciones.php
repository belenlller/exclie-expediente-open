<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones;

use App\Domain\Demo\Soluciones\Avisos\SolucionAvisos;
use App\Domain\Demo\Soluciones\Cobros\SolucionCobros;
use App\Domain\Demo\Soluciones\Conciliacion\SolucionConciliacion;
use App\Domain\Demo\Soluciones\DatosUnidos\SolucionDatosUnidos;
use App\Domain\Demo\Soluciones\IaSinEsperas\SolucionIaSinEsperas;
use App\Domain\Demo\Soluciones\LlenarBien\SolucionLlenarBien;
use App\Domain\Demo\Soluciones\Mudanza\SolucionMudanza;
use App\Domain\Demo\Soluciones\TodosConectados\SolucionTodosConectados;

/** Pestañas de `/demo-soluciones`, en el orden en que se pintan. Solo las terminadas: lo que no está aquí no se menciona. */
final class CatalogoDeSoluciones
{
    /** Clave (la de la dirección: minúsculas y guiones) => clase. Cada renglón es una pestaña y una tarjeta del índice. */
    private const SOLUCIONES = [
        'datos-unidos' => SolucionDatosUnidos::class,
        'cobros' => SolucionCobros::class,
        'mudanza' => SolucionMudanza::class,
        'avisos' => SolucionAvisos::class,
        'ia-sin-esperas' => SolucionIaSinEsperas::class,
        'llenar-bien' => SolucionLlenarBien::class,
        'todos-conectados' => SolucionTodosConectados::class,
    ];

    /** Páginas con dirección propia que no son pestaña: clave => [clase, pestaña de la que son parte]. */
    private const PARTES = [
        'conciliacion' => [SolucionConciliacion::class, 'cobros'],
    ];

    /** @return list<string> todas las páginas, sean o no pestaña */
    public function claves(): array
    {
        return [...array_keys(self::SOLUCIONES), ...array_keys(self::PARTES)];
    }

    public function buscar(string $clave): ?SolucionDeMuestra
    {
        $clase = self::SOLUCIONES[$clave] ?? self::PARTES[$clave][0] ?? null;

        return $clase === null ? null : app($clase);
    }

    /** Pestaña que se marca al ver esa página: la suya o la de la solución de la que es parte. */
    public function pestanaDe(string $clave): ?string
    {
        return isset(self::SOLUCIONES[$clave]) ? $clave : self::PARTES[$clave][1] ?? null;
    }

    /** Archivo de textos de la pestaña: lang/<idioma>/<esto>.php. */
    public static function textos(string $clave): string
    {
        return 'demo_solucion_'.str_replace('-', '_', $clave);
    }

    /** @return list<array{clave: string, pestana: string}> */
    public function pestanas(string $idioma): array
    {
        return array_map(fn (string $clave): array => [
            'clave' => $clave,
            'pestana' => (string) __(self::textos($clave).'.pestana', [], $idioma),
        ], array_keys(self::SOLUCIONES));
    }
}
