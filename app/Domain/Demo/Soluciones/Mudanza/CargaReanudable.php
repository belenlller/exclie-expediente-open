<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Mudanza;

/**
 * Repite en memoria la carga grabada, cortada donde diga el visitante. Es la misma regla que usa la pieza en Python
 * (`mudanza/load.py`): cada renglón y su línea en la libreta se guardan en la misma transacción, así que al seguir se salta
 * exactamente lo que ya quedó. Con `$conLibreta` en false se ve qué pasa sin ella: se empieza de nuevo y lo guardado se duplica.
 */
final class CargaReanudable
{
    /** @param  list<array{0: string, 1: string, 2: string, 3: int}>  $renglones  los de CorridaGrabada::renglones() */
    public function __construct(private readonly array $renglones) {}

    /** @return array{estados: list<string>, guardados: int, deshechos: int, al_seguir: int, final: int, dobles: int, huella: string} */
    public function correr(int $corte, bool $conLibreta = true): array
    {
        $destino = $libreta = [];
        $this->cargar(array_slice($this->renglones, 0, $corte, true), $destino, $libreta, $corte);
        $guardados = $libreta;

        $this->cargar($conLibreta ? array_diff_key($this->renglones, $libreta) : $this->renglones, $destino, $libreta);

        $estados = [];
        foreach (array_keys($this->renglones) as $i) {
            $estados[] = isset($guardados[$i]) ? 'antes' : ($i < $corte ? 'deshecho' : 'despues');
        }

        return [
            'estados' => $estados, 'guardados' => count($guardados), 'deshechos' => max(0, $corte - count($guardados)),
            'al_seguir' => count($destino) - count($guardados), 'final' => count($destino), 'dobles' => count($destino) - count(array_unique($destino)),
            'huella' => self::huella($destino),
        ];
    }

    /** La de la pieza en Python (`units` en `mudanza/demo.py`): SHA-256 de las huellas de renglón, ordenadas. */
    public static function huella(array $huellas): string
    {
        sort($huellas, SORT_STRING);

        return hash('sha256', implode("\n", $huellas));
    }

    /** Carga por transacciones. Si la corriente se va (`$corte`) con una a medias, esa transacción no deja nada. */
    private function cargar(array $pendientes, array &$destino, array &$libreta, ?int $corte = null): void
    {
        foreach ($this->porTransaccion($pendientes) as $lote) {
            if ($corte !== null && isset($this->renglones[$corte]) && $this->renglones[$corte][3] === $this->renglones[array_key_first($lote)][3]) {
                return;
            }
            foreach ($lote as $i => $renglon) {
                $destino[] = $renglon[2];
                $libreta[$i] = true;
            }
        }
    }

    /** @return array<int, array<int, array{0: string, 1: string, 2: string, 3: int}>> */
    private function porTransaccion(array $renglones): array
    {
        $lotes = [];
        foreach ($renglones as $i => $renglon) {
            $lotes[$renglon[3]][$i] = $renglon;
        }

        return $lotes;
    }
}
