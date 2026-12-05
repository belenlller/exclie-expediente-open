<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo: claude-opus-4-8 para el Residente (scope expediente).
 * Sin esto, AiUsageTracker se salta el registro de consumo cuando la
 * cuenta Anthropic se active. Precios provider en USD por 1M tokens
 * (Opus 4.8: $5 in / $25 out); créditos ajustables por el administrador en admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        $providerId = DB::table('ai_providers')->where('slug', 'anthropic')->value('id');
        if (! $providerId) {
            return;
        }

        $exists = DB::table('ai_models')->where('slug', 'claude-opus-4-8')->exists();
        if ($exists) {
            return;
        }

        DB::table('ai_models')->insert([
            'ai_provider_id' => $providerId,
            'slug' => 'claude-opus-4-8',
            'model_string' => 'claude-opus-4-8',
            'display_name' => 'Claude Opus 4.8',
            'provider_input_price' => 5.0,
            'provider_output_price' => 25.0,
            'credits_per_1k_input' => 8.0,
            'credits_per_1k_output' => 40.0,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('ai_models')->where('slug', 'claude-opus-4-8')->delete();
    }
};
