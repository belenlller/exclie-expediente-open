<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

/**
 * Formas de pago y su clase para el corte. Efectivo es caja; tarjeta y transferencia son banco; convenio, cortesía y puntos no
 * se cobran (la venta cuenta, el dinero no entra). Sin cheque: casi no
 * existe en la ventanilla de una clínica japonesa.
 */
enum FormaDePago: string
{
    case Efectivo = 'efectivo';
    case Debito = 'debito';
    case Credito = 'credito';
    case Transferencia = 'transferencia';
    case Convenio = 'convenio';
    case Cortesia = 'cortesia';
    case Puntos = 'puntos';

    public const CLASES = ['caja', 'banco', 'no_cobrado'];

    /** @return 'caja'|'banco'|'no_cobrado' */
    public function clase(): string
    {
        return match ($this) {
            self::Efectivo => 'caja',
            self::Debito, self::Credito, self::Transferencia => 'banco',
            self::Convenio, self::Cortesia, self::Puntos => 'no_cobrado',
        };
    }
}
