<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ai_usage_logs.response_ms era unsignedSmallInteger (máx 65,535 ms): las
 * llamadas largas (Opus > 65 s) fallaban al registrar el consumo con
 * SQLSTATE 22003. Ampliar a unsignedInteger (~49 días) es aditivo/seguro.
 * Es la única columna de milisegundos/duración con tipo pequeño (verificado
 * en information_schema de PROD el 2026-10-02).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->unsignedInteger('response_ms')->nullable()->change();
        });
    }

    public function down(): void
    {
        // No se reduce de vuelta: truncaría/rechazaría latencias > 65,535 ms ya guardadas.
    }
};
