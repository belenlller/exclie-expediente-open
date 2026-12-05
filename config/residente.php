<?php

/*
|--------------------------------------------------------------------------
| El Residente / MIP — modelo (LLM) por zona
|--------------------------------------------------------------------------
|
| Mapa scope→modelo del asistente. El scope 'expediente' usa la cadena
| clínica (Vertex-Claude → Anthropic → Gemini) y este valor es el modelo
| Claude objetivo; 'consultorio' y 'mip' van directo al provider indicado.
| Overrides por área dentro de consultorio: 'consultorio.dietas', etc.
| Todo modelo listado aquí debe tener su fila en ai_models para que el
| tracking de créditos cobre correctamente.
|
*/

return [

    'models' => [
        'expediente' => env('RESIDENTE_MODEL_EXPEDIENTE', 'claude-opus-5-5'),
        'consultorio' => env('RESIDENTE_MODEL_CONSULTORIO', 'gemini-3.8-flash'),
        'mip' => env('RESIDENTE_MODEL_MIP', 'gemini-3.8-flash'),
        // Acompañante psicológico: cadena clínica (Vertex-Claude → Anthropic
        // → Gemini). Opus 5.5 (decisión de producto 2026-09-23): verificado en
        // Vertex global y más barato que Sonnet 5/Opus 5 ($4/$20 por 1M).
        'psicologico' => env('RESIDENTE_MODEL_PSICOLOGICO', 'claude-opus-5-5'),
    ],

    // Overrides por área del consultorio. Ej.: 'dietas' => 'gemini-3.5-pro'.
    'area_models' => [],

];
