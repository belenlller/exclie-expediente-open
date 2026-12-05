<?php

/*
|--------------------------------------------------------------------------
| IA con datos de pacientes (PHI) — enrutamiento y presupuesto
|--------------------------------------------------------------------------
|
| Cumplimiento 2026, Fase 4. Toda llamada a un modelo que lleve datos de
| un paciente pasa por Vertex AI (Gemini y Claude en el proyecto GCP de
| Exclie, cubiertos por el contrato de Google Cloud). La API directa de
| Google AI Studio (GEMINI_API_KEY) queda solo para llamadas SIN PHI
| (nutrición, figuras, imágenes de recetas) o como respaldo que hay que
| encender explícitamente.
|
| Excepción decidida por el responsable del producto (2026-10-19): el Residente del
| expediente usa primero Anthropic directo (créditos de la cuenta) con
| tope de gasto mensual; al tope, o sin ANTHROPIC_API_KEY, cae a Vertex.
| Anthropic queda listado como sub-encargado en el aviso de privacidad.
|
*/

return [

    'vertex' => [
        // Proyecto GCP. Por defecto el mismo que usa Claude en Vertex.
        'project' => env('VERTEX_AI_PROJECT', env('VERTEX_ANTHROPIC_PROJECT', env('GOOGLE_CLOUD_PROJECT_ID'))),

        // Región de Gemini en Vertex. Los Gemini 3.x del proyecto configurado solo
        // existen en 'global' (verificado 2026-10-19: us-central1 → 404).
        'gemini_region' => env('VERTEX_GEMINI_REGION', 'global'),

        // Encendido por defecto. En false, las llamadas con PHI fallan con
        // un mensaje claro salvo que allow_direct_fallback esté en true.
        'enabled' => env('VERTEX_AI_ENABLED', true),

        // IDs de AI Studio que en Vertex tienen otro nombre.
        'model_aliases' => [
            'gemini-3.1-pro' => 'gemini-3.1-pro-preview',
            'gemini-3-pro' => 'gemini-3.1-pro-preview',
            'gemini-3.5-pro' => 'gemini-3.1-pro-preview',
            'gemini-flash-latest' => 'gemini-3.8-flash',
            'gemini-pro-latest' => 'gemini-3.1-pro-preview',
        ],
    ],

    // Respaldo a la API directa (AI Studio / Anthropic) para llamadas con
    // PHI cuando Vertex no responde. APAGADO por defecto: encenderlo
    // implica mandar PHI fuera del contrato de Google Cloud.
    'allow_direct_fallback' => env('AI_PHI_ALLOW_DIRECT_API', false),

    'anthropic_direct' => [
        // Residente del expediente con Anthropic directo como primera opción.
        'enabled' => env('RESIDENTE_ANTHROPIC_DIRECT', true),

        // Modelo en la API de Anthropic (mismo ID que en Vertex).
        'model' => env('RESIDENTE_ANTHROPIC_MODEL', 'claude-opus-5-5'),

        // Tope de gasto mensual en USD (mes calendario, UTC). Al llegar,
        // el Residente cae a Vertex automáticamente hasta el mes siguiente.
        // US$300 de créditos ÷ ~3 meses de piloto ≈ 100.
        'monthly_cap_usd' => (float) env('ANTHROPIC_MONTHLY_CAP_USD', 100),

        // Precio por 1M tokens (USD) para estimar el gasto. Opus 5.5:
        // $4 entrada / $20 salida (config/residente.php, 2026-09-23).
        'price_input_per_mtok' => (float) env('ANTHROPIC_PRICE_INPUT_MTOK', 4.0),
        'price_output_per_mtok' => (float) env('ANTHROPIC_PRICE_OUTPUT_MTOK', 20.0),
    ],

];
