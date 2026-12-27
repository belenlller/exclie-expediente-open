<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Mudanza;

use App\Domain\Demo\Soluciones\SolucionDeMuestra;

/**
 * Pestaña «mudanza». Enseña una corrida grabada de la pieza y recalcula aquí tres cosas con lo que elige el
 * visitante: la carga cortada, la comprobación de un destino dañado y la hoja de capacidad. No abre ninguna conexión.
 */
final class SolucionMudanza implements SolucionDeMuestra
{
    public const IMAGENES_MAXIMO = 50_000_000;

    public const KB_MAXIMO = 200_000;

    /** Tamaño inventado para la hoja de capacidad; no es el de ninguna institución. */
    public const DE_EJEMPLO = ['imagenes' => 2_000_000, 'kb' => 500];

    private const MB_DE_BASE = 100.0;

    public function __construct(private readonly CorridaGrabada $corrida) {}

    public function vista(): string
    {
        return 'demo-japon.soluciones.mudanza';
    }

    public function reglas(): array
    {
        return [
            'corte' => ['nullable', 'integer', 'between:0,'.count($this->corrida->renglones())],
            'sin_libreta' => ['nullable', 'in:1'],
            'dano' => ['nullable', 'string', 'in:'.implode(',', ComprobacionDeEstudios::DANOS)],
            'imagenes' => ['nullable', 'integer', 'between:1,'.self::IMAGENES_MAXIMO],
            'kb' => ['nullable', 'integer', 'between:1,'.self::KB_MAXIMO],
        ];
    }

    public function datos(array $entrada, string $idioma): array
    {
        $grabada = $this->corrida->todo();
        $renglones = $this->corrida->renglones();
        $corte = (int) ($entrada['corte'] ?? intdiv(count($renglones), 2));
        $conLibreta = ! isset($entrada['sin_libreta']);
        $dano = $entrada['dano'] ?? null;
        $tamano = array_map(intval(...), array_intersect_key($entrada, self::DE_EJEMPLO)) + self::DE_EJEMPLO;

        $carga = (new CargaReanudable($renglones))->correr($corte, $conLibreta);
        $tablas = [];
        foreach ($renglones as $i => [$tabla, $estado]) {
            $tablas[$tabla][] = [$carga['estados'][$i], $estado];
        }

        return [
            'grabada' => $grabada, 'total' => count($renglones), 'corte' => $corte, 'con_libreta' => $conLibreta, 'carga' => $carga, 'tablas' => $tablas,
            'misma_huella' => hash_equals($grabada['load']['fingerprint'], $carga['huella']),
            'dano' => $dano, 'comprobacion' => (new ComprobacionDeEstudios($grabada['studies']))->comprobar($dano), 'estudios' => count($grabada['studies']),
            'tamano' => $tamano,
            'capacidad' => (new HojaDeCapacidad($grabada['capacity']['speed'], $grabada['capacity']['assumptions']))->calcular($tamano['imagenes'], $tamano['kb'] / 1000, self::MB_DE_BASE),
        ];
    }
}
