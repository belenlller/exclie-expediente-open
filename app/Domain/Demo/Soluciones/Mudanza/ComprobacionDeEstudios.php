<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Mudanza;

use InvalidArgumentException;

/** Daña a propósito los estudios ya cargados y los compara con el origen de tres maneras: cuántos son, cuánto suman y la huella de cada uno. */
final class ComprobacionDeEstudios
{
    public const DANOS = ['falta', 'cruzados', 'fecha'];

    /** @param  list<array{0: string, 1: int, 2: string}>  $estudios  número, importe y renglón completo como texto */
    public function __construct(private readonly array $estudios) {}

    /** @return array{pruebas: array<string, array{origen: int, destino: int, bien: bool}>, malos: list<int>, cuadra: bool} */
    public function comprobar(?string $dano): array
    {
        $destino = $this->danar($dano);
        $malos = [];
        foreach ($this->estudios as $i => $e) {
            if (! isset($destino[$i]) || ! hash_equals(hash('sha256', $e[2]), hash('sha256', $destino[$i][2]))) {
                $malos[] = $i;
            }
        }
        $total = count($this->estudios);
        $pruebas = [
            'cuantos' => [$total, count($destino)],
            'suma' => [array_sum(array_column($this->estudios, 1)), array_sum(array_column($destino, 1))],
            'huella' => [$total, $total - count($malos)],
        ];
        $pruebas = array_map(fn (array $p): array => ['origen' => $p[0], 'destino' => $p[1], 'bien' => $p[0] === $p[1]], $pruebas);

        return ['pruebas' => $pruebas, 'malos' => $malos, 'cuadra' => ! in_array(false, array_column($pruebas, 'bien'), true)];
    }

    /** @return array<int, array{0: string, 1: int, 2: string}> */
    private function danar(?string $dano): array
    {
        $destino = $this->estudios;
        $a = intdiv(count($destino), 3);
        $b = $a + 1;
        while ($destino[$b][1] === $destino[$a][1]) {
            $b++;
        }
        match ($dano) {
            null => null,
            'falta' => $destino = array_diff_key($destino, [$a => true]),
            'cruzados' => [$destino[$a], $destino[$b]] = [self::conImporte($destino[$a], $destino[$b][1]), self::conImporte($destino[$b], $destino[$a][1])],
            'fecha' => $destino[$a][2] = (string) preg_replace_callback('/("study_date":"\d{4}-\d{2}-\d)(\d)/', fn (array $m): string => $m[1].(((int) $m[2] + 1) % 10), $destino[$a][2]),
            default => throw new InvalidArgumentException($dano),
        };

        return $destino;
    }

    private static function conImporte(array $estudio, int $importe): array
    {
        return [$estudio[0], $importe, str_replace('"fee":'.$estudio[1].',', '"fee":'.$importe.',', $estudio[2])];
    }
}
