<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega modelos IA faltantes al catalogo (ai_models) de forma idempotente.
 *
 * - NO elimina filas existentes.
 * - NO modifica precios de modelos ya registrados.
 * - La tabla ai_models NO tiene columnas sort_order/display_order en esta fase;
 *   por lo tanto solo se usa `is_active` para distinguir vigentes de historicos.
 *
 * Modelos a agregar (solo si no existen):
 *   - gemini-2.5-flash-lite  (Google) in=0.1 / out=0.4 cr/1K
 *   - gemini-3-pro-image-preview (Google, imagen) in=2.5 / out=10 cr/1K
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ai_models')) {
            return;
        }

        $googleId = DB::table('ai_providers')->where('slug', 'google')->value('id');
        if (!$googleId) {
            return;
        }

        $now = now();

        $newModels = [
            [
                'slug' => 'gemini-2.5-flash-lite',
                'model_string' => 'gemini-2.5-flash-lite',
                'display_name' => 'Gemini 2.5 Flash Lite',
                'provider_input_price' => 0.0500,
                'provider_output_price' => 0.2000,
                'credits_per_1k_input' => 0.1000,
                'credits_per_1k_output' => 0.4000,
            ],
            [
                'slug' => 'gemini-3-pro-image-preview',
                'model_string' => 'gemini-3-pro-image-preview',
                'display_name' => 'Gemini 3 Pro (imagen)',
                'provider_input_price' => 1.2500,
                'provider_output_price' => 5.0000,
                'credits_per_1k_input' => 2.5000,
                'credits_per_1k_output' => 10.0000,
            ],
        ];

        foreach ($newModels as $m) {
            $exists = DB::table('ai_models')->where('slug', $m['slug'])->exists();
            if ($exists) {
                continue;
            }

            DB::table('ai_models')->insert([
                'ai_provider_id' => $googleId,
                'slug' => $m['slug'],
                'model_string' => $m['model_string'],
                'display_name' => $m['display_name'],
                'provider_input_price' => $m['provider_input_price'],
                'provider_output_price' => $m['provider_output_price'],
                'credits_per_1k_input' => $m['credits_per_1k_input'],
                'credits_per_1k_output' => $m['credits_per_1k_output'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Desactivar historicos (NO borrar) — siguen siendo referencia en ai_usage_logs.
        if (Schema::hasColumn('ai_models', 'is_active')) {
            DB::table('ai_models')
                ->whereIn('slug', ['gemini-2.0-flash', 'gemini-1.5-flash'])
                ->update(['is_active' => false, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('ai_models')) {
            return;
        }

        // Revertir solo los modelos nuevos introducidos por esta migracion.
        DB::table('ai_models')
            ->whereIn('slug', ['gemini-2.5-flash-lite', 'gemini-3-pro-image-preview'])
            ->delete();

        // Reactivar historicos para dejarlos como estaban.
        if (Schema::hasColumn('ai_models', 'is_active')) {
            DB::table('ai_models')
                ->whereIn('slug', ['gemini-2.0-flash', 'gemini-1.5-flash'])
                ->update(['is_active' => true, 'updated_at' => now()]);
        }
    }
};
