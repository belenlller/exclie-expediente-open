<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Arranque y candado de la cadena de huellas de una bitácora (tabla bitacora_cadenas). Un renglón por tabla:
 * hasta qué id había renglones antes de la cadena, cuántos eran y la huella de arranque (eslabón cero).
 * Se crea una vez y no se edita ni se borra. Ver App\Domain\Clinical\Services\CadenaDeHuellas.
 */
class BitacoraCadena extends Model
{
    protected $table = 'bitacora_cadenas';

    protected $primaryKey = 'cadena';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $casts = [
        'arranque_despues_de_id' => 'integer',
        'renglones_previos' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El arranque de una cadena de bitácora no se edita (NOM-024 6.6.1).'));
        static::deleting(fn () => throw new LogicException('El arranque de una cadena de bitácora no se borra (NOM-024 6.6.1).'));
    }
}
