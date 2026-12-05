<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Informe para aseguradora multi-consulta (2026-10-02): guarda qué consultas se usaron,
 * cuál fue la principal, la fecha de inicio confirmada, los códigos CIE-10/CIE-11 y los
 * datos faltantes que reportó la IA. Solo aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('consultation_insurance_reports', 'meta')) {
            Schema::table('consultation_insurance_reports', function (Blueprint $table) {
                $table->json('meta')->nullable()->after('output_tokens');
            });
        }
    }

    public function down(): void
    {
        Schema::table('consultation_insurance_reports', function (Blueprint $table) {
            $table->dropColumn('meta');
        });
    }
};
