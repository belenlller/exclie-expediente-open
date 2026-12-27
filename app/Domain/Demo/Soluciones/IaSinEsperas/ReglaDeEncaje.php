<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\IaSinEsperas;

/**
 * Regla de encaje de la pestaña «IA sin esperas»: compara lo que pide una vacante con lo que una persona puede probar. No usa IA.
 * Copia en PHP de `engine/rule.py` de la pieza `ia-sin-esperas`, del mismo autor; una prueba exige el mismo resultado en todos
 * los pares de la corrida grabada.
 *
 * Cada fuente (currículum, nota de entrevista) dice una de tres cosas de un requisito: lo apoya, lo niega (o muestra menos de lo
 * pedido) o lo menciona sin decir cuánto. Si se contradicen, o si nadie lo menciona, queda «por confirmar»: el silencio nunca es un no.
 */
final class ReglaDeEncaje
{
    public const LO_TIENE = 'met';

    public const NO_LO_TIENE = 'not_met';

    public const POR_CONFIRMAR = 'to_confirm';

    /** Mes fijo para «a la fecha»: la misma corrida da siempre el mismo número. */
    private const HASTA_HOY = '2026-12';

    private const JLPT = ['N5', 'N4', 'N3', 'N2', 'N1'];

    /**
     * @param  list<array<string, mixed>>  $requisitos
     * @param  list<array<string, mixed>>  $pruebas
     * @return array{group: string, rows: list<array<string, mixed>>}
     */
    public function comparar(array $requisitos, array $pruebas): array
    {
        $filas = array_map(fn (array $r): array => ['must' => $r['must'], 'asked' => $r['quote'], ...$this->juzgar($r, $pruebas)], $requisitos);
        $obligatorios = array_column(array_filter($filas, fn (array $f): bool => $f['must']), 'verdict');

        return [
            'group' => match (true) {
                in_array(self::NO_LO_TIENE, $obligatorios, true) => 'missing',
                in_array(self::POR_CONFIRMAR, $obligatorios, true) => 'ask_first',
                default => 'all_required',
            },
            'rows' => $filas,
        ];
    }

    /** Un requisito como «React o Vue» vale lo que valga su mejor opción. */
    private function juzgar(array $requisito, array $pruebas): array
    {
        if ($requisito['any_of'] === ['other']) {
            return ['verdict' => self::POR_CONFIRMAR, 'why' => 'not_comparable', 'skill' => 'other', 'proof' => []];
        }
        $orden = [self::LO_TIENE => 0, self::POR_CONFIRMAR => 1, self::NO_LO_TIENE => 2];
        $opciones = array_map(fn (string $s): array => $this->juzgarHabilidad($requisito, $s, $pruebas), $requisito['any_of']);
        usort($opciones, fn (array $a, array $b): int => [$orden[$a['verdict']], $a['proof'] === []] <=> [$orden[$b['verdict']], $b['proof'] === []]);

        return $opciones[0];
    }

    private function juzgarHabilidad(array $requisito, string $habilidad, array $pruebas): array
    {
        $suyas = array_values(array_filter($pruebas, fn (array $p): bool => $p['skill'] === $habilidad));
        $dicen = [];
        foreach (['cv', 'note'] as $fuente) {
            $dicen = [...$dicen, ...$this->loQueDice($requisito, array_values(array_filter($suyas, fn (array $p): bool => $p['source'] === $fuente)))];
        }
        $apoya = in_array('supports', $dicen, true);
        $niega = in_array('fails', $dicen, true);
        [$veredicto, $motivo] = match (true) {
            $apoya && $niega => [self::POR_CONFIRMAR, 'contradiction'],
            $apoya => [self::LO_TIENE, 'shown'],
            $niega => [self::NO_LO_TIENE, in_array('lacks', array_column($suyas, 'stance'), true) ? 'stated_lack' : 'less_than_asked'],
            default => [self::POR_CONFIRMAR, $suyas === [] ? 'not_mentioned' : 'amount_missing'],
        };

        return ['verdict' => $veredicto, 'why' => $motivo, 'skill' => $habilidad,
            'proof' => array_map(fn (array $p): array => ['source' => $p['source'], 'quote' => $p['quote']], $suyas)];
    }

    /** @return list<string> supports, fails o unknown */
    private function loQueDice(array $requisito, array $pruebas): array
    {
        $dice = in_array('lacks', array_column($pruebas, 'stance'), true) ? ['fails'] : [];
        $tiene = array_values(array_filter($pruebas, fn (array $p): bool => $p['stance'] === 'has'));
        if ($tiene === []) {
            return $dice;
        }
        if ($requisito['min_years'] !== null) {
            $anios = $this->anios($tiene);

            return [...$dice, $anios === null ? 'unknown' : ($anios >= $requisito['min_years'] ? 'supports' : 'fails')];
        }
        if ($requisito['min_jlpt'] !== null) {
            $niveles = array_map(fn (string $n): int => (int) array_search($n, self::JLPT, true), array_filter(array_column($tiene, 'jlpt')));

            return [...$dice, $niveles === [] ? 'unknown' : (max($niveles) >= array_search($requisito['min_jlpt'], self::JLPT, true) ? 'supports' : 'fails')];
        }

        return [...$dice, 'supports'];
    }

    /** Meses que cubren los trabajos con fecha (los encimados cuentan una vez) o los años que dice el texto: lo que sea mayor. */
    private function anios(array $pruebas): ?float
    {
        $meses = [];
        $cantidades = [];
        foreach ($pruebas as $p) {
            if ($p['from'] !== null && $p['to'] !== null) {
                for ($m = $this->mes($p['from']); $m <= $this->mes($p['to']); $m++) {
                    $meses[$m] = true;
                }
            }
            if ($p['years'] !== null) {
                $cantidades[] = (float) $p['years'];
            }
        }
        if ($meses !== []) {
            $cantidades[] = count($meses) / 12;
        }

        return $cantidades === [] ? null : round(max($cantidades), 2);
    }

    private function mes(string $texto): int
    {
        [$anio, $mes] = explode('-', $texto === 'present' ? self::HASTA_HOY : $texto);

        return (int) $anio * 12 + (int) $mes;
    }
}
