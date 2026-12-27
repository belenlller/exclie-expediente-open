<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

use App\Domain\Demo\Soluciones\SolucionDeMuestra;

/** Pestaña «conciliación de cobros por dependencia»: el motor recalcula en cada petición con lo que elige el visitante. */
final class SolucionConciliacion implements SolucionDeMuestra
{
    /** Tope del pago parcial: menos que el total de ese estudio (E-03) aun con tasa 0. */
    public const PARCIAL_MAXIMO = 11000;

    public const ALTERADO_MAXIMO = 99999;

    public const TASA_MAXIMA = 20;

    /** Valores de ejemplo. La tasa no es una regla de Japón: es un dato que el visitante cambia. */
    public const DE_EJEMPLO = ['tasa' => 10, 'pago_parcial' => 3700, 'importe_alterado' => 3690];

    public function vista(): string
    {
        return 'demo-japon.soluciones.conciliacion';
    }

    public function reglas(): array
    {
        return array_fill_keys(CasosFicticios::ESCENARIOS, ['nullable', 'in:1']) + [
            'tasa' => ['nullable', 'integer', 'between:0,'.self::TASA_MAXIMA],
            'pago_parcial' => ['nullable', 'integer', 'between:0,'.self::PARCIAL_MAXIMO],
            'importe_alterado' => ['nullable', 'integer', 'between:0,'.self::ALTERADO_MAXIMO],
        ];
    }

    public function datos(array $entrada, string $idioma): array
    {
        $valores = array_map(intval(...), array_intersect_key($entrada, self::DE_EJEMPLO)) + self::DE_EJEMPLO;
        $escenarios = array_values(array_filter(CasosFicticios::ESCENARIOS, fn (string $e): bool => isset($entrada[$e])));

        $moneda = new Moneda($valores['tasa']);
        $casos = new CasosFicticios($moneda, $escenarios, $valores['pago_parcial'], $valores['importe_alterado']);
        $desglose = new DesgloseDeFormas($moneda);
        $corte = new CorteDeCaja($moneda, $desglose);
        $estudios = $casos->estudios();

        $foto = CorteDeCaja::foto($corte->calcular($estudios, $casos->alCerrar())['totales']);
        $resultado = $corte->calcular($estudios, $casos->cobros(), [CasosFicticios::CORTE => $foto]);
        $conciliacion = (new ConciliacionPorDependencia($moneda, $desglose))->calcular($estudios, $casos->cobros());

        // La fuente no compara el precio con lo cobrado y lo por cobrar: este aviso se agrega aquí, con la resta de la pantalla.
        $revisar = $resultado['revisar'];
        foreach ($conciliacion['estudios'] as $e) {
            if (Moneda::hayDiferencia($e['diferencia'])) {
                $revisar[] = ['tipo' => 'precio_difiere', 'referencia' => $e['id'], 'diferencia' => $e['diferencia'], 'campos' => []];
            }
        }

        return [
            'valores' => $valores, 'escenarios' => $escenarios, 'conciliacion' => $conciliacion, 'corte' => $resultado, 'al_cerrar' => $foto,
            'revisar' => $revisar, 'honorarios' => $this->honorarios($estudios, $moneda),
        ];
    }

    private function honorarios(array $estudios, Moneda $moneda): array
    {
        $motor = new HonorariosPorRegla($moneda, CasosFicticios::REGLAS);
        $filas = [];
        foreach ($estudios as $e) {
            foreach ($e['servicios'] as $s) {
                $filas[] = ['estudio' => $e['id'], 'dependencia' => $e['dependencia'], 'servicio' => $s['servicio'], 'precio' => (float) $s['precio']]
                    + $motor->de($s['servicio'], $e['dependencia'], (float) $s['precio']);
            }
        }

        return $filas;
    }
}
