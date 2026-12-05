<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cumplimiento 2026 · Fase 4: por dónde salió cada llamada de IA
 * ('anthropic-direct', 'vertex-anthropic', 'vertex-gemini'...). El tope
 * mensual del Residente con Anthropic directo suma sobre esta columna.
 * Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ai_usage_logs', 'provider_route')) {
            Schema::table('ai_usage_logs', function (Blueprint $table) {
                $table->string('provider_route', 40)->nullable()->after('feature');
                $table->index(['provider_route', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ai_usage_logs', 'provider_route')) {
            Schema::table('ai_usage_logs', function (Blueprint $table) {
                $table->dropIndex(['provider_route', 'created_at']);
                $table->dropColumn('provider_route');
            });
        }
    }
};
