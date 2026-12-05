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
                'slug' => 'gemini-3.5-flash',
                'model_string' => 'gemini-3.5-flash',
                'display_name' => 'Gemini 3.5 Flash',
                'provider_input_price' => 1.50,
                'provider_output_price' => 9.00,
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
            'gemini-3.5-flash',
        ])->delete();
    }
};
