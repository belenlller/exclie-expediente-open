<?php

namespace Database\Seeders;

use App\Models\AiModel;
use App\Models\AiProvider;
use Illuminate\Database\Seeder;

/**
 * Agrega modelos que usan los servicios existentes y que no estaban
 * en el seeder de Fase 1. También actualiza model_string de los existentes
 * para que coincidan con lo que los servicios realmente envían a la API.
 */
class AiModelsPhase3Seeder extends Seeder
{
    public function run(): void
    {
        $google = AiProvider::where('slug', 'google')->firstOrFail();

        // Gemini 1.5 Flash — usado por MedGema y LabResultAi
        AiModel::updateOrCreate(
            ['slug' => 'gemini-1.5-flash'],
            [
                'ai_provider_id' => $google->id,
                'model_string' => 'gemini-1.5-flash',
                'display_name' => 'Gemini 1.5 Flash',
                'provider_input_price' => 0.075,
                'provider_output_price' => 0.30,
                'credits_per_1k_input' => 0.15,
                'credits_per_1k_output' => 0.60,
                'is_active' => true,
            ],
        );

        // Actualizar gemini-2.5-flash: model_string debe ser 'gemini-2.5-flash'
        // (no el preview string) porque eso es lo que los servicios envían al SDK
        AiModel::where('slug', 'gemini-2.5-flash')
            ->update(['model_string' => 'gemini-2.5-flash']);

        // Actualizar gemini-2.5-pro: model_string debe coincidir con SDK
        AiModel::where('slug', 'gemini-2.5-pro')
            ->update(['model_string' => 'gemini-2.5-pro']);

        // Actualizar imagen-4.0: model_string para búsqueda por slug
        AiModel::where('slug', 'imagen-4.0')
            ->update(['model_string' => 'imagen-4.0-generate-001']);

        $this->command->info('AI Models Phase 3: '
            .AiModel::count().' modelos totales.');
    }
}
