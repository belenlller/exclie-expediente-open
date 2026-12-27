<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones;

use App\Domain\Demo\Soluciones\Cobros\SolucionCobros;
use App\Domain\Demo\Soluciones\DatosUnidos\SolucionDatosUnidos;
use App\Domain\Demo\Soluciones\IaSinEsperas\SolucionIaSinEsperas;
use App\Domain\Demo\Soluciones\LlenarBien\SolucionLlenarBien;
use App\Domain\Demo\Soluciones\Mudanza\CorridaGrabada;
use App\Domain\Demo\Soluciones\TodosConectados\SolucionTodosConectados;

/**
 * Tarjetas del índice: el problema en una frase y su resultado (`demo_soluciones.tarjetas`). Las cifras no están escritas en los
 * textos: salen de la misma corrida grabada que enseña cada página, así que no pueden contradecirla.
 */
final class TarjetasDelIndice
{
    public function __construct(private readonly CatalogoDeSoluciones $catalogo, private readonly CorridaGrabada $mudanza) {}

    /** @return list<array{clave: string, pestana: string, problema: string, resultado: string}> */
    public function para(string $idioma): array
    {
        return array_map(function (array $p) use ($idioma): array {
            $texto = fn (string $cual): string => (string) __("demo_soluciones.tarjetas.{$p['clave']}.{$cual}", $this->cifras($p['clave'], $idioma), $idioma);

            return [...$p, 'problema' => $texto('problema'), 'resultado' => $texto('resultado')];
        }, $this->catalogo->pestanas($idioma));
    }

    /** @return array<string, string> */
    private function cifras(string $clave, string $idioma): array
    {
        $n = fn (int|float $x, int $decimales = 0): string => number_format($x, $decimales);

        switch ($clave) {
            case 'datos-unidos':
                $e = $this->json(SolucionDatosUnidos::CORRIDA)['score']['studies'];

                return ['total' => $n(array_sum($e)), 'bien' => $n($e['right']), 'revision' => $n($e['in_review']), 'mal' => $n($e['wrong'])];
            case 'cobros':
                return ['n' => $n(SolucionCobros::corrida()['months']['ten_times']['studies'])];
            case 'mudanza':
                $azar = $this->mudanza->todo()['random_cuts'];

                return ['iguales' => $n($azar['same']), 'veces' => $n($azar['times'])];
            case 'avisos':
                $g = $this->json('demo-japon/avisos/shift.json')['totals'];

                return ['antes' => $n($g['without_filter']), 'avisos' => $n($g['alerts'])];
            case 'ia-sin-esperas':
                $c = SolucionIaSinEsperas::grabacion()['waiting']['race'][$idioma]['arms'];

                return ['sin' => $n($c['cold_whole']['first']['median'], 2), 'con' => $n($c['prepared_parts']['first']['median'], 2), 'n' => $n($c['prepared_parts']['first']['n'])];
            case 'llenar-bien':
                $t = SolucionLlenarBien::medicion()['totals'];

                return ['total' => $n($t['planted']), 'antes' => $n($t['usual']), 'con' => $n($t['new'])];
            case 'todos-conectados':
                $c = SolucionTodosConectados::corrida()['cuts'];

                return ['cortes' => $n($c['kills']), 'total' => $n($c['expected']), 'perdidas' => $n($c['lost']), 'repetidas' => $n($c['repeated'])];
            default:
                return [];
        }
    }

    /** @return array<string, mixed> */
    private function json(string $archivo): array
    {
        return json_decode((string) file_get_contents(resource_path($archivo)), true, 512, JSON_THROW_ON_ERROR);
    }
}
