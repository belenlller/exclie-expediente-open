<?php

/*
| Documentos clínicos emitidos con e.firma (programa Cumplimiento 2026, Fase 2).
| Nada aquí es secreto: la llave maestra vive en Cloud KMS (prod) o se deriva de APP_KEY (local/tests).
*/
return [
    // Fecha de corte del despliegue gradual: médicos creados desde aquí ven la función (además de Super Admin y
    // ux_overrides.compliance_2026). Ver App\Domain\Signing\Services\ComplianceRollout.
    'rollout_cutoff' => env('COMPLIANCE_2026_START', '2026-10-20 00:00:00'),

    // kms (PROD) | local (dev/tests). Custodia de la .key del médico (sobre XChaCha20-Poly1305 + KEK).
    'custodian' => env('SIGNING_CUSTODIAN', env('APP_ENV') === 'production' ? 'kms' : 'local'),
    'kms_key' => env('SIGNING_KMS_KEY'),

    // Ventana de desbloqueo (horas) tras teclear la contraseña de la e.firma.
    'unlock_hours' => (int) env('SIGNING_UNLOCK_HOURS', 12),
    'unlock_cookie' => env('APP_ENV') === 'production' ? '__Host-esign' : 'exclie_esign',
    'unlock_max_failures_per_hour' => 5,
    // La ventana además queda ligada a la sesión de Laravel (cerrar sesión o expirar la sesión la invalida).
    'bind_session' => true,

    // Autoridades certificadoras del SAT de confianza (PEM) y responders OCSP.
    'sat_ca_dir' => resource_path('certs/sat/ac'),
    'sat_ocsp_dir' => resource_path('certs/sat/ocsp'),
    'verify_chain' => env('SIGNING_VERIFY_CHAIN', true),
    'ocsp_url' => env('SIGNING_OCSP_URL', 'https://cfdi.sat.gob.mx/edofiel'),
    'ocsp_timeout' => 6,
    // Si el OCSP no responde, se acepta con estado "desconocido" y se bloquea la firma pasadas estas horas.
    'ocsp_unknown_grace_hours' => 72,

    // NOM-151 (constancia de conservación) por sellado de tiempo RFC 3161 de un PSC acreditado por Economía.
    // Por defecto "demo" (TSA propia de Exclie, rotulada como demostración, solo Cumplimiento 2026; requiere
    // `php artisan exclie:nom151:demo-tsa`). Con PSC contratado: NOM151_DRIVER=rfc3161 + NOM151_TSA_URL (+ credenciales y CA).
    'nom151' => [
        'driver' => env('NOM151_DRIVER', 'demo'),
        'provider' => env('NOM151_PROVIDER', ''),
        'tsa_url' => env('NOM151_TSA_URL'),
        'auth_header' => env('NOM151_TSA_AUTH_HEADER'), // p. ej. "Authorization: Bearer ..."
        'ca_file' => env('NOM151_TSA_CA'),               // PEM de la CA del PSC para verificar su firma
        'timeout' => (int) env('NOM151_TIMEOUT', 15),
        // Demostración (NOM151_DRIVER=demo): TSA propia de Exclie, solo documentos de usuarios con Cumplimiento 2026.
        'demo_dir' => env('NOM151_DEMO_DIR', storage_path('app/nom151-demo')),
    ],

    'verify_url' => env('SIGNING_VERIFY_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/v'),
    'custody_consent_version' => '2026-10-20',
];
