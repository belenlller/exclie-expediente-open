<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * legacy_quarantine — registra filas legacy que NO se pueden migrar limpio
 * (FK rota, rol incorrecto, datos inválidos, etc.). Permite revisión manual
 * post-import sin bloquear el flujo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legacy_quarantine', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->string('command', 100)->index()
                ->comment('Comando que produjo la cuarentena (ej: exclie:v2:migrate-consultations)');
            $table->string('table_name', 100)->index()
                ->comment('Tabla legacy de origen (ej: consultas, agendas)');
            $table->bigInteger('legacy_id')->unsigned()
                ->comment('ID en la tabla legacy de origen');
            $table->string('reason', 191)->index()
                ->comment('Motivo de cuarentena (ej: medico_no_es_rol_3, paciente_no_existe)');
            $table->json('raw_json')->nullable()
                ->comment('Snapshot de la fila legacy completa (para reconstrucción manual)');
            $table->json('context')->nullable()
                ->comment('Contexto adicional (FK lookups que fallaron, etc.)');
            $table->timestamps();

            $table->unique(['command', 'table_name', 'legacy_id'], 'uq_quarantine_origin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legacy_quarantine');
    }
};
