<?php

/*
|--------------------------------------------------------------------------
| «Mi copia»: copia completa y cifrada del expediente para el médico (28-nov-2026)
|--------------------------------------------------------------------------
| NOM-004 (5.4): el expediente es del prestador que lo genera. NOM-024 (6.6.6): exportar la información del
| paciente. El médico titular (o el administrador de su establecimiento) se lleva todo lo que ya puede ver, en
| archivos abiertos y con un visor que abre sin Exclie, dentro de un ZIP cifrado con AES-256.
*/

return [

    // Interruptor general. Apagada (por omisión): no aparece en el menú, la pantalla y sus rutas responden 404 y el
    // Residente no la ofrece; la limpieza programada (exclie:copia-completa:purgar) sigue corriendo para borrar lo que
    // haya quedado. Se enciende con COPIA_COMPLETA_ACTIVA=true en el .env de producción.
    'enabled' => (bool) env('COPIA_COMPLETA_ACTIVA', false),

    // Cola y conexión. 'backups' tiene worker propio en producción (--timeout=900, 512 MB) para que una copia
    // grande no detenga correos ni notificaciones. Conexión nula = la del .env (QUEUE_CONNECTION).
    'queue' => env('COPIA_COMPLETA_QUEUE', 'backups'),
    'connection' => env('COPIA_COMPLETA_QUEUE_CONNECTION'),

    // Carpeta absoluta donde se arman y se guardan los paquetes. Por omisión, dentro de storage/app/private (nunca
    // expuesta). En el servidor conviene apuntarla al volumen de datos, que tiene espacio (ver informe).
    'dir' => env('COPIA_COMPLETA_DIR', storage_path('app/private/copias-completas')),

    // El enlace de descarga vive esto desde que la copia queda lista; al vencer se borra el paquete.
    'link_ttl_hours' => (int) env('COPIA_COMPLETA_TTL_HORAS', 24),

    // La contraseña vive cifrada en caché mientras la copia avanza: cada bloque de pacientes la renueva por estas horas.
    // Si nada avanza en ese tiempo (worker caído), caduca, la copia se da por detenida y se borra lo escrito.
    'idle_hours' => 3,

    // Tope absoluto para armar una copia, avance o no: más allá se detiene y se borra lo escrito.
    'max_build_hours' => 24,

    // Entre una solicitud y otra del mismo usuario.
    'cooldown_minutes' => (int) env('COPIA_COMPLETA_ENFRIAMIENTO_MIN', 30),

    // Topes de disco, en GiB. El servidor comparte el disco interno con todo lo demás: un disco lleno tumba la base
    // de datos y a otros sistemas. Se revisan al pedirla, al contar y justo antes de cifrar.
    'max_package_gb' => (float) env('COPIA_COMPLETA_TOPE_PAQUETE_GB', 10),
    'max_total_gb' => (float) env('COPIA_COMPLETA_TOPE_TOTAL_GB', 20),
    'min_free_gb' => (float) env('COPIA_COMPLETA_RESERVA_LIBRE_GB', 8),

    // Troceado del trabajo: cada lote escribe pacientes hasta este tiempo o este número, y encola el siguiente.
    'batch_seconds' => 120,
    'batch_patients' => 500,
    // Pacientes que se precargan juntos (una consulta SQL por tabla para todo el bloque).
    'chunk_patients' => 25,

    // Un paquete cifrado se puede atacar fuera de línea sin límite de intentos: 16 caracteres como mínimo, y la
    // pantalla ofrece generar una clave aleatoria para anotarla.
    'password_min' => 16,

    'format_version' => '1.0',

    // Claves que nunca salen en el paquete, además de las de data-export.redact (contraseñas, tokens, llaves).
    // Coincidencia por contención de nombre de columna. pacs_url cubre pacs_url y pacs_url_enc: el enlace a un PACS
    // externo suele llevar usuario y contraseña del PACS (RadiologyUpload::encryptPacsLink).
    // Columnas que nunca salen, por nombre exacto: direcciones IP y dispositivo de quien sea (versiones, notas
    // aclaratorias, consentimientos, eventos de firma, bitácora). La copia no lleva rastreo técnico de personas.
    'drop_columns' => ['ip', 'ip_address', 'user_agent', 'requested_ip', 'downloaded_ip', 'last_viewed_ip', 'privacy_accepted_ip'],

    'redact' => [
        'pacs_url',
        'verification_token',
        'token_hash',
        'google_meet_link',
    ],
];
