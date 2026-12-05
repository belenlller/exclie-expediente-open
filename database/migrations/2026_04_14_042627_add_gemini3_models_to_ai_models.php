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

        $models = [
            [
                'ai_provider_id' => $google->id,
                'slug' => 'gemini-3-flash-preview',
                'model_string' => 'gemini-3-flash-preview',
                'display_name' => 'Gemini 3 Flash',
                'provider_input_price' => 0.10,
                'provider_output_price' => 0.40,
                'credits_per_1k_input' => 0.5,
                'credits_per_1k_output' => 2.0,
                'is_active' => true,
            ],
            [
                'ai_provider_id' => $google->id,
                'slug' => 'gemini-3.1-pro-preview',
                'model_string' => 'gemini-3.1-pro-preview',
                'display_name' => 'Gemini 3.1 Pro',
                'provider_input_price' => 1.25,
                'provider_output_price' => 5.00,
                'credits_per_1k_input' => 2.5,
                'credits_per_1k_output' => 10.0,
                'is_active' => true,
            ],
        ];

        foreach ($models as $model) {
            AiModel::updateOrCreate(
                ['slug' => $model['slug']],
                $model,
            );
        }
    }

    public function down(): void
    {
        AiModel::whereIn('slug', [
            'gemini-3-flash-preview',
            'gemini-3.1-pro-preview',
        ])->delete();
    }
};
