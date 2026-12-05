<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Cola
    |--------------------------------------------------------------------------
    | El worker de producción corre con --timeout=300 y es uno solo para toda la cola.
    | Un respaldo en la cola 'default' detendría correos, indexación y notificaciones.
    |
    | Requiere un worker dedicado en el servidor:
    |   php artisan queue:work database --queue=backups --timeout=900 --tries=2
    */
    'queue' => env('DATA_EXPORT_QUEUE', 'backups'),

    'connection' => env('DATA_EXPORT_QUEUE_CONNECTION', null),

    /*
    |--------------------------------------------------------------------------
    | Almacenamiento y entrega
    |--------------------------------------------------------------------------
    | El ZIP se escribe en streaming al disco configurado. La descarga NO es una URL firmada
    | del bucket: pasa por una ruta autenticada de la app (token de un solo uso + dueño
    | verificado + borrado tras descarga). Una URL firmada de GCS no puede garantizar el
    | un-solo-uso; la ruta de la app sí.
    |
    | v1: disco 'local' (storage/app/private). Cambiar a 'gcs' es solo config, pero requiere
    | verificar antes el stream wrapper de google/cloud-storage para escritura en streaming.
    |
    | El ZIP NO va cifrado (decisión 2026-08-19: debe abrirse con doble clic en Windows y
    | macOS). Por eso el enlace es efímero y de un solo uso.
    */
    'disk' => env('DATA_EXPORT_DISK', 'local'),

    'path' => 'data-exports',

    // Decisión 2026-08-19: rango acordado 4–12 h (default 8 h). El enlace nace cuando el ZIP
    // está listo, no al solicitarlo — un médico que pide su respaldo de noche debe poder
    // abrirlo en la mañana. Condición de la decisión: la interfaz DEBE mostrar estos tiempos
    // (cuánto tarda, cuánto vive el enlace, un solo uso, borrado tras descarga/vencimiento)
    // para que el vencimiento nunca tome a nadie por sorpresa.
    'link_ttl_minutes' => env('DATA_EXPORT_LINK_TTL', 480),

    'single_use_link' => true,

    // Borrar el objeto en cuanto se descargue. Si no se descarga, lo barre el retention.
    'delete_after_download' => true,

    'retention_hours' => env('DATA_EXPORT_RETENTION_HOURS', 48),

    /*
    |--------------------------------------------------------------------------
    | Límites
    |--------------------------------------------------------------------------
    */
    'max_concurrent_per_owner' => 1,

    // Cooldown entre respaldos del mismo titular. Un respaldo completo es caro.
    'cooldown_minutes' => env('DATA_EXPORT_COOLDOWN', 60),

    /*
    |--------------------------------------------------------------------------
    | Exclusiones — el respaldo lleva el expediente, no la instalación
    |--------------------------------------------------------------------------
    | Claves que jamás deben salir en el paquete, sin importar de qué modelo vengan.
    | Se aplica sobre cada fila ya transformada, como última red antes de escribir.
    |
    | Los tokens de acceso por enlace importan tanto como las llaves de API: dan entrada
    | a expedientes sin necesidad de login.
    */
    'redact' => [
        'password',
        'remember_token',
        'api_key',
        'api_token',
        'access_token',
        'refresh_token',
        'secret',
        'private_key',
        'stripe_secret',
        'temporary_password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'magic_link_token',
        'share_token',
        'portal_token',
    ],

    /*
    |--------------------------------------------------------------------------
    | Formato
    |--------------------------------------------------------------------------
    | Versión del modelo intermedio de datos/. Se escribe en MANIFIESTO.json.
    | Subirla cuando cambie la forma de la salida, para que un lector viejo lo detecte.
    */
    'format_version' => '1.0',

    'locale' => 'es',

];
