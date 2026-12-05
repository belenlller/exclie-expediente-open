<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Vigencia de recetas
    |--------------------------------------------------------------------------
    | La receta la expide el MÉDICO con un tratamiento de N días (campo
    | `duration`, ej. "7 días") y una frecuencia de toma. La vigencia se calcula
    | desde la fecha de la consulta + los días del tratamiento indicado.
    | Estos valores solo se usan como FALLBACK cuando la duración no es
    | interpretable (PRN, "a libre demanda", vacío).
    */

    // Días antes del fin en que una receta se marca "por vencer".
    'expiring_soon_days' => 3,

    // Días de vigencia por defecto por grupo COFEPRIS, cuando `duration` no es
    // interpretable. ⚠️ VALORES POR DEFECTO — CONFIRMAR CONTRA COFEPRIS
    // (Reglamento de Insumos para la Salud). NO tomar como dato verificado.
    'fallback_days_by_group' => [
        'I'       => 30,  // Estupefacientes (receta especial, surtido único) — CONFIRMAR
        'II'      => 30,  // Psicotrópicos — CONFIRMAR
        'III'     => 30,  // Benzodiacepinas / opioides menores — CONFIRMAR
        'IV'      => 30,  // Antibióticos / hormonales — CONFIRMAR
        'V'       => 90,  // Venta libre con prescripción — CONFIRMAR
        'default' => 30,  // Receta médica normal (controlled_group NULL) — CONFIRMAR
    ],

];
