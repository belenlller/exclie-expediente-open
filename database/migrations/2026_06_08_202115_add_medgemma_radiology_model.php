<?php

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $google = AiProvider::where('slug', 'google')->first();
        if (! $google) {
            return;
        }

        // MedGemma 1.5 4B Multimodal — modelo de Google Health AI Developer
        // Foundations especializado en radiología, desplegado en Vertex AI
        // Model Garden como endpoint dedicado (RTX PRO 6000 + g4-standard-48,
        // scale-to-zero).
        //
        // Facturación real GCP: $5.18/hora de GPU prendida (no por token).
        // Para integrarlo al sistema de créditos Exclie tratamos cada reporte
        // como 1 unidad → 1000 "tokens virtuales" output × 45 cr/1K = 45 créditos
        // por estudio interpretado. Cubre el peor caso (1 reporte aislado con
        // cold start + idle ≈ $17 MXN bruto) con margen ~2.6x.
        AiModel::updateOrCreate(
            ['slug' => 'medgemma-1.5-4b'],
            [
                'ai_provider_id' => $google->id,
                'slug' => 'medgemma-1.5-4b',
                'model_string' => 'medgemma-1.5-4b-it',
                'display_name' => 'MedGemma 1.5 4B (Radiología)',
                'provider_input_price' => 1.00, // ~$1 USD por reporte (peor caso conservador)
                'provider_output_price' => 0.00,
                'credits_per_1k_input' => 0.0,
                'credits_per_1k_output' => 45.0, // 1 reporte = 1 unit × 1000 tokens virt × 45/1000 = 45 cr
                'is_active' => true,
            ],
        );
    }

    public function down(): void
    {
        AiModel::where('slug', 'medgemma-1.5-4b')->delete();
    }
};
