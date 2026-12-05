<?php

/*
|--------------------------------------------------------------------------
| Cuenta Demo — org aislada con datos 100% ficticios (cero PHI real)
|--------------------------------------------------------------------------
| Un solo usuario nivel Médico compartido por todos los visitantes.
| El wallet demo se restaura a daily_credits cada día a las reset_hour
| (tz de abajo) vía exclie:demo:reset (cron) + fallback lazy en el login.
*/

return [
    'enabled' => env('DEMO_ENABLED', false),

    'user_email' => env('DEMO_USER_EMAIL', 'demo@exclie.test'),
    'user_name' => 'Dr. Demo Exclie',
    'org_slug' => env('DEMO_ORG_SLUG', 'exclie-demo'),
    'org_name' => 'Exclie Demo',

    'daily_credits' => (float) env('DEMO_DAILY_CREDITS', 1000),
    'reset_hour' => 8,
    'timezone' => 'America/Chihuahua',

    // Volúmenes del reseed diario
    'volumes' => [
        'historic_patients' => 100,
        'new_patients_today' => 3,
        'appointments_today' => 15,
    ],

    'exhausted_message' => 'Se acabaron los créditos demo de hoy. Se restauran mañana a las 8:00 am.',
    'restricted_message' => 'Esta acción no está disponible en la cuenta demo.',

    // Marker persistente (system_settings) del último reset completado
    'last_reset_setting_key' => 'demo.last_reset_at',

    /*
    |----------------------------------------------------------------------
    | Sandbox efímero (plan 2026-07-29)
    |----------------------------------------------------------------------
    | Cada visitante del botón del login recibe su propia organización
    | desechable: usa TODO el sistema (incluida la IA en vivo) y al expirar
    | se borra completa. Dos evaluadores simultáneos nunca se pisan.
    */
    'ephemeral' => [
        'ttl_minutes' => (int) env('DEMO_TTL_MINUTES', 120),

        // Volumen del escenario: chico a propósito para que el clic sea rápido.
        'historic_patients' => (int) env('DEMO_EPH_PATIENTS', 8),
        'appointments_today' => (int) env('DEMO_EPH_APPOINTMENTS', 5),

        // Cap de IA POR SESIÓN (además del tope global de abajo).
        'session_credits' => (float) env('DEMO_SESSION_CREDITS', 150),

        // Freno global: si se rebasa el gasto del día, las sesiones nuevas
        // siguen funcionando pero sin IA en vivo (el escenario ya trae
        // informes IA precocinados, así que la demo no se ve pobre).
        'daily_global_credits' => (float) env('DEMO_DAILY_GLOBAL_CREDITS', 5000),

        // Sesiones nuevas por IP por hora (puerta pública).
        'max_per_ip_hourly' => (int) env('DEMO_MAX_PER_IP_HOURLY', 3),
    ],

    /*
    | Rutas prohibidas en demo: todo lo que SALE al mundo real o cobra.
    | Se comparan contra el nombre de la ruta (str_contains).
    */
    'blocked_route_patterns' => [
        'impersonate',
        'stripe',
        'payment',
        'recharge',
        'checkout',
        'invitations',       // invitar médicos = correos reales
        'invite',
        'telemedicine',      // crea eventos de Google Meet reales
        'google',            // OAuth / Calendar / Drive
        'assign-account',    // manda credenciales al paciente por WhatsApp
        'share',             // compartir expediente con terceros
        'magic',
        'questionnaire-invitation',
        'messages.send',
        'contact',
    ],
];
