<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Los mapas anatómicos ahora los generamos nosotros
     * (`tools/dermatomes/build_dermatome_svg.py`) y cada región lleva
     * `data-dermatome`, así que la detección del dermatoma es exacta y ya no
     * depende del color.
     *
     * `fill_color` deja de ser un mapeo adivinado y pasa a ser la fuente de
     * verdad del color con que se pinta cada región: sirve para la leyenda y
     * para mantener el catálogo y el SVG sincronizados.
     */
    private const COLOR_POR_REGION = [
        'trigeminal' => '#f2b8c6',
        'cervical' => '#a5c8f0',
        'toracic' => '#a8dcc0',
        'lumbar' => '#f5d79b',
        'sacro' => '#c9b3e8',
    ];

    public function up(): void
    {
        foreach (self::COLOR_POR_REGION as $region => $color) {
            DB::table('dermatomes')->where('region', $region)->update(['fill_color' => $color]);
        }

        // Los códigos espinales del catálogo usan regiones cervical/toracica/…
        // Si alguna fila quedó sin color (región no contemplada), se deduce del
        // prefijo del código para no dejar huecos en la leyenda.
        $porPrefijo = ['V' => 'trigeminal', 'C' => 'cervical', 'T' => 'toracic', 'L' => 'lumbar', 'S' => 'sacro'];
        foreach (DB::table('dermatomes')->whereNull('fill_color')->get(['id', 'code']) as $d) {
            $region = $porPrefijo[strtoupper(substr($d->code, 0, 1))] ?? null;
            if ($region) {
                DB::table('dermatomes')->where('id', $d->id)
                    ->update(['fill_color' => self::COLOR_POR_REGION[$region]]);
            }
        }
    }

    public function down(): void
    {
        DB::table('dermatomes')->update(['fill_color' => null]);
    }
};
