<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'api_key' => env('GOOGLE_API_KEY'),
        'places_api_key' => env('GOOGLE_PLACES_API_KEY'),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
    ],

    'exclie_studio' => [
        'premier_model' => env('EXCLIE_PREMIER_CLINICAL_MODEL', 'claude-opus-5-5'),
        'premier_provider' => env('EXCLIE_PREMIER_CLINICAL_PROVIDER', 'anthropic'),
        'vertex_region' => env('EXCLIE_PREMIER_VERTEX_REGION', 'us-east5'),
        'vertex_project' => env('GOOGLE_CLOUD_PROJECT_ID'),
        'sources_bucket' => env('EXCLIE_BUILDER_SOURCES_BUCKET', 'exclie-builder-sources'),
        'platform_fee_usd' => env('EXCLIE_BUILDER_PLATFORM_FEE_USD', 100),
        'session_token_cap' => env('EXCLIE_BUILDER_TOKEN_CAP', 800000),
        'enabled' => env('EXCLIE_BUILDER_ENABLED', true),
        // Whitelist por email durante fase pre-launch privado. Vacío = todos los Médicos/Super Admin.
        'access_whitelist' => array_filter(array_map('trim', explode(',', (string) env('EXCLIE_BUILDER_WHITELIST', '')))),
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        // Default global model — Gemini 3.8 Flash (2026-09-23: $0.75/$3.75 por 1M tokens vs $1.50/$9 de 3.5 Flash). 3.5 Flash queda como fallback GA en buildModelCandidates().
        'model' => env('GEMINI_MODEL', 'gemini-3.8-flash'),
        // Per-service overrides — todos en 3.8 Flash. Fallback en buildModelCandidates(): 3.5 Flash → 2.5 Pro/Flash → alias -latest.
        'virtual_doctor_model' => env('GEMINI_VIRTUAL_DOCTOR_MODEL', 'gemini-3.8-flash'),
        'medgema_model' => env('GEMINI_MEDGEMA_MODEL', 'gemini-3.8-flash'),
        'informes_model' => env('GEMINI_INFORMES_MODEL', 'gemini-3.8-flash'),
        // Minutes to cache the resolved model (avoids countTokens probe on every request).
        'model_cache_ttl' => env('GEMINI_MODEL_CACHE_TTL', 15),
        // Vertex AI (optional — uses Developer API by default)
        'use_vertex' => env('GEMINI_USE_VERTEX', false),
        'vertex_project' => env('GEMINI_VERTEX_PROJECT'),
        'vertex_region' => env('GEMINI_VERTEX_REGION', 'us-central1'),
    ],

    'biosignal_engine' => [
        'url' => env('BIOSIGNAL_ENGINE_URL', 'http://127.0.0.1:8001'),
        'timeout' => env('BIOSIGNAL_ENGINE_TIMEOUT', 300),
    ],

    'google_healthcare' => [
        'project_id' => env('GOOGLE_HC_PROJECT_ID'),
        'location' => env('GOOGLE_HC_LOCATION', 'us-central1'),
        'dataset' => env('GOOGLE_HC_DATASET'),
        'dicom_store' => env('GOOGLE_HC_DICOM_STORE'),
        'fhir_store' => env('GOOGLE_HC_FHIR_STORE'),
        'credentials_path' => env('GOOGLE_APPLICATION_CREDENTIALS'),
        // ¿Se escribe en Google Healthcare? Cubre la copia STOW-RS de las subidas DICOM (job y /imaging/upload)
        // y el envío de pacientes al FHIR Store (/imaging/sync-patient, healthcare:seed). Apagado por decisión
        // del responsable del producto (2026-11-09): producción vive en el servidor, Google es reserva y no se le manda PHI.
        // Encenderlo solo si la instalación usa Google Healthcare. La lectura de estudios viejos no depende de esto.
        'write_enabled' => filter_var(env('GOOGLE_HC_WRITE_ENABLED', false), FILTER_VALIDATE_BOOL),
    ],

    'browsershot' => [
        'chrome_path' => env('BROWSERSHOT_CHROME_PATH', '/usr/bin/chromium-browser'),
    ],

    'ga4' => [
        'measurement_id' => env('GA4_MEASUREMENT_ID'),
    ],

    'clarity' => [
        'project_id' => env('CLARITY_PROJECT_ID'),
    ],

    'ai_credits' => [
        'default_balance' => env('AI_CREDITS_DEFAULT_BALANCE', 1000),
        'default_grace_limit' => env('AI_CREDITS_GRACE_LIMIT', -500),
        // Cada paciente nuevo nace con 500 créditos Exclie a bajo costo por
        // token (urgencia/supervivencia, NO ilimitados). grace muy amplio: una
        // sesión con datos importantes puede terminar en negativo.
        'patient_initial_balance' => env('AI_CREDITS_PATIENT_INITIAL', 500),
        'patient_grace_limit' => env('AI_CREDITS_PATIENT_GRACE', -100000),
    ],

    'verificamex' => [
        'token' => env('VERIFICAMEX_TOKEN'),
        'base_url' => env('VERIFICAMEX_BASE_URL', 'https://api.verificamex.com'),
    ],

    'exclie_voice' => [
        'url' => env('EXCLIE_VOICE_URL'),
        'jwt_secret' => env('EXCLIE_INTERNAL_JWT_SECRET'),
    ],

    'medgemma' => [
        'enabled' => env('MEDGEMMA_ENABLED', false),
        'mock_enabled' => env('MEDGEMMA_MOCK_ENABLED', false),
        'project_id' => env('MEDGEMMA_PROJECT_ID', env('GOOGLE_CLOUD_PROJECT', '')),
        'location' => env('MEDGEMMA_LOCATION', 'us-central1'),
        'endpoint_id' => env('MEDGEMMA_ENDPOINT_ID', ''),
        'model' => env('MEDGEMMA_MODEL', 'medgemma-1.5-4b'),
        // Dedicated DNS para endpoints "Acceso público dedicado" desplegados
        // desde Vertex Model Garden. Si está vacío, usa el dominio compartido.
        'dedicated_dns' => env('MEDGEMMA_DEDICATED_DNS'),
        // Endpoint opcional MedGemma 27B multimodal en las A100 (plan Imagen
        // de la Mujer): MG/US se rutean allá cuando está configurado.
        'endpoint_27b_id' => env('MEDGEMMA_27B_ENDPOINT_ID', ''),
        'dedicated_dns_27b' => env('MEDGEMMA_27B_DEDICATED_DNS'),
    ],

];
