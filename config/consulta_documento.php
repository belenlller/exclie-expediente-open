<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Pantalla nueva de captura de consulta («la nota como documento»)
    |--------------------------------------------------------------------------
    |
    | Apagador sin despliegue. En false, /v2/consultations/create-documento manda a la pantalla de hoy
    | (conservando los parámetros de la URL) y el aviso para probarla no se muestra. Encendida por omisión.
    | Tras cambiarla en producción: `php artisan config:clear && php artisan config:cache`.
    |
    */

    'activa' => (bool) env('CONSULTA_DOCUMENTO_ACTIVA', true),

];
