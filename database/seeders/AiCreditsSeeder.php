<?php

namespace Database\Seeders;

use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiWallet;
use App\Models\User;
use Illuminate\Database\Seeder;

class AiCreditsSeeder extends Seeder
{
    public function run(): void
    {
        // --- Proveedores ---
        $google = AiProvider::updateOrCreate(
            ['slug' => 'google'],
            ['name' => 'Google (Gemini / Vertex AI / Imagen)', 'is_active' => true],
        );

        $anthropic = AiProvider::updateOrCreate(
            ['slug' => 'anthropic'],
            ['name' => 'Anthropic (Claude)', 'is_active' => true],
        );

        // --- Modelos ---
        $models = [
            // Google
            [
                'ai_provider_id' => $google->id,
                'slug' => 'gemini-2.5-flash',
                'model_string' => 'gemini-2.5-flash-preview-05-20',
                'display_name' => 'Gemini 2.5 Flash',
                'provider_input_price' => 0.15,
                'provider_output_price' => 0.60,
                'credits_per_1k_input' => 0.3,
                'credits_per_1k_output' => 1.2,
            ],
            [
                'ai_provider_id' => $google->id,
                'slug' => 'gemini-2.5-pro',
                'model_string' => 'gemini-2.5-pro-preview-05-06',
                'display_name' => 'Gemini 2.5 Pro',
                'provider_input_price' => 1.25,
                'provider_output_price' => 10.00,
                'credits_per_1k_input' => 2.5,
                'credits_per_1k_output' => 20.0,
            ],
            [
                'ai_provider_id' => $google->id,
                'slug' => 'gemini-3-flash-preview',
                'model_string' => 'gemini-3-flash-preview',
                'display_name' => 'Gemini 3 Flash',
                'provider_input_price' => 0.10,
                'provider_output_price' => 0.40,
                'credits_per_1k_input' => 0.5,
                'credits_per_1k_output' => 2.0,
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
            ],
            [
                'ai_provider_id' => $google->id,
                'slug' => 'gemini-3.8-flash',
                'model_string' => 'gemini-3.8-flash',
                'display_name' => 'Gemini 3.8 Flash',
                'provider_input_price' => 0.75,
                'provider_output_price' => 3.75,
                'credits_per_1k_input' => 1.2,
                'credits_per_1k_output' => 6.0,
            ],
            [
                'ai_provider_id' => $google->id,
                'slug' => 'imagen-4.0',
                'model_string' => 'imagen-4.0-generate-001',
                'display_name' => 'Imagen 4.0',
                'provider_input_price' => 0.04,  // por imagen, no por token
                'provider_output_price' => 0.00,
                'credits_per_1k_input' => 40.0,  // 1 imagen = 1000 "tokens virtuales" = 40 créditos
                'credits_per_1k_output' => 0.0,
            ],
            // Anthropic
            [
                'ai_provider_id' => $anthropic->id,
                'slug' => 'claude-opus-5-5',
                'model_string' => 'claude-opus-5-5',
                'display_name' => 'Claude Opus 5.5',
                'provider_input_price' => 4.00,
                'provider_output_price' => 20.00,
                'credits_per_1k_input' => 6.4,
                'credits_per_1k_output' => 32.0,
            ],
            [
                'ai_provider_id' => $anthropic->id,
                'slug' => 'claude-opus-4',
                'model_string' => 'claude-opus-4-20250514',
                'display_name' => 'Claude Opus 4',
                'provider_input_price' => 15.00,
                'provider_output_price' => 75.00,
                'credits_per_1k_input' => 30.0,
                'credits_per_1k_output' => 150.0,
            ],
        ];

        foreach ($models as $model) {
            AiModel::updateOrCreate(
                ['slug' => $model['slug']],
                $model,
            );
        }

        // IDs retirados por el proveedor (404): ya no se siembran. Si la fila
        // existe (historial de consumo la referencia), solo se desactiva —
        // nunca se borra. Idempotente: correr el seeder N veces da lo mismo.
        AiModel::whereIn('slug', ['gemini-2.0-flash', 'claude-sonnet-4'])
            ->update(['is_active' => false]);

        // --- Wallets iniciales para usuarios existentes ---
        $defaultBalance = config('services.ai_credits.default_balance', 1000);
        $defaultGraceLimit = config('services.ai_credits.default_grace_limit', -500);

        User::whereDoesntHave('aiWallet')
            ->each(function (User $user) use ($defaultBalance, $defaultGraceLimit) {
                AiWallet::create([
                    'user_id' => $user->id,
                    'balance' => $defaultBalance,
                    'grace_limit' => $defaultGraceLimit,
                ]);
            });

        $this->command->info('AI Credits seeded: '
            . AiProvider::count() . ' providers, '
            . AiModel::count() . ' models, '
            . AiWallet::count() . ' wallets.');
    }
}
