<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Proveedores de IA (Google, Anthropic, etc.)
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 30)->unique();       // google, anthropic
            $table->string('name', 100);                 // Google (Gemini / Vertex AI)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // 2. Catálogo de modelos con precios y conversión a créditos
        Schema::create('ai_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_provider_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 50)->unique();        // gemini-2.5-flash
            $table->string('model_string', 100);         // gemini-2.5-flash-preview-05-20
            $table->string('display_name', 100);         // Gemini 2.5 Flash
            $table->decimal('provider_input_price', 10, 4)->default(0);   // USD por 1M tokens input
            $table->decimal('provider_output_price', 10, 4)->default(0);  // USD por 1M tokens output
            $table->decimal('credits_per_1k_input', 10, 4)->default(0);   // créditos por 1K tokens input
            $table->decimal('credits_per_1k_output', 10, 4)->default(0);  // créditos por 1K tokens output
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('is_active');
        });

        // 3. Monedero por usuario
        Schema::create('ai_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('balance', 14, 4)->default(0);       // saldo actual en créditos
            $table->decimal('grace_limit', 14, 4)->default(-500); // límite de gracia (negativo = permite sobregiro)
            $table->timestamps();
        });

        // 4. Historial de movimientos del monedero
        Schema::create('ai_wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_wallet_id')->constrained()->cascadeOnDelete();
            $table->enum('type', ['recharge', 'usage', 'refund', 'adjustment', 'bonus']);
            $table->decimal('amount', 14, 4);                    // positivo = ingreso, negativo = egreso
            $table->decimal('balance_after', 14, 4);             // saldo después de la transacción
            $table->string('description', 255)->nullable();
            $table->nullableMorphs('reference');                 // reference_type + reference_id (AiUsageLog, AiRecharge, etc.)
            $table->timestamps();

            $table->index('type');
            $table->index('created_at');
        });

        // 5. Registro de recargas/pagos
        Schema::create('ai_recharges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->decimal('credits', 14, 4);                   // créditos añadidos
            $table->decimal('amount_usd', 10, 4)->default(0);    // monto pagado en USD
            $table->string('payment_method', 50)->nullable();    // stripe, manual, bonus
            $table->string('payment_reference', 255)->nullable(); // stripe payment intent ID, etc.
            $table->enum('status', ['pending', 'completed', 'failed', 'refunded'])->default('pending');
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        // 6. Log detallado de cada petición IA
        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ai_model_id')->constrained()->cascadeOnDelete();
            $table->string('feature', 80);                       // virtual-doctor, chef, lab-results, etc.
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->storedAs('input_tokens + output_tokens');
            $table->decimal('credits_input', 10, 4)->default(0);
            $table->decimal('credits_output', 10, 4)->default(0);
            $table->decimal('credits_total', 10, 4)->storedAs('credits_input + credits_output');
            $table->decimal('cost_usd', 10, 6)->default(0);     // costo real del proveedor
            $table->string('context', 255)->nullable();           // patient_id, consultation_id, etc.
            $table->unsignedSmallInteger('response_ms')->nullable(); // latencia de respuesta
            $table->boolean('is_error')->default(false);
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['feature', 'created_at']);
            $table->index(['ai_model_id', 'created_at']);
        });

        // 7. Límites de uso por usuario
        Schema::create('ai_rate_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('max_requests_per_minute')->default(10);
            $table->unsignedInteger('max_requests_per_hour')->default(100);
            $table->unsignedInteger('max_tokens_per_day')->default(500000);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_rate_limits');
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_recharges');
        Schema::dropIfExists('ai_wallet_transactions');
        Schema::dropIfExists('ai_wallets');
        Schema::dropIfExists('ai_models');
        Schema::dropIfExists('ai_providers');
    }
};
