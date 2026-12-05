<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo ai_models: modelos de la migración 2026-09-23 (decisión de producto).
 *
 * - claude-opus-5-5  (Anthropic/Vertex) $4 in / $20 out por 1M tokens.
 * - gemini-3.8-flash (Google)           $0.75 in / $3.75 out por 1M tokens.
 *
 * Aditiva e idempotente: solo inserta si el slug no existe; NO toca filas
 * existentes ni precios ya ajustados en admin. Sin la fila, AiProxyService
 * (firstOrFail por slug) truena y AiUsageTracker no registra el consumo.
 * Créditos = 1.6x el precio provider (misma proporción que Opus 4.8/5);
 * El administrador los ajusta en admin.
 */
return new class extends Migration
{
    private const MODELS = [
        'anthropic' => [
            'slug' => 'claude-opus-5-5',
            'model_string' => 'claude-opus-5-5',
            'display_name' => 'Claude Opus 5.5',
            'provider_input_price' => 4.0,
            'provider_output_price' => 20.0,
            'credits_per_1k_input' => 6.4,
            'credits_per_1k_output' => 32.0,
        ],
        'google' => [
            'slug' => 'gemini-3.8-flash',
            'model_string' => 'gemini-3.8-flash',
            'display_name' => 'Gemini 3.8 Flash',
            'provider_input_price' => 0.75,
            'provider_output_price' => 3.75,
            'credits_per_1k_input' => 1.2,
            'credits_per_1k_output' => 6.0,
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('ai_models') || ! Schema::hasTable('ai_providers')) {
            return;
        }

        foreach (self::MODELS as $providerSlug => $model) {
            $providerId = DB::table('ai_providers')->where('slug', $providerSlug)->value('id');
            if (! $providerId) {
                continue;
            }

            if (DB::table('ai_models')->where('slug', $model['slug'])->exists()) {
                continue;
            }

            DB::table('ai_models')->insert($model + [
                'ai_provider_id' => $providerId,
                'is_active' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('ai_models')->whereIn('slug', ['claude-opus-5-5', 'gemini-3.8-flash'])->delete();
    }
};
