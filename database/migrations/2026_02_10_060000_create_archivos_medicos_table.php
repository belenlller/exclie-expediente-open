<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('archivos_medicos', function (Blueprint $table) {
            $table->id(); // bigint unsigned

            // Spanish column names per spec; reference existing English tables.
            $table->foreignId('paciente_id')
                ->constrained('patients')
                ->cascadeOnDelete();

            $table->foreignId('consulta_id')
                ->nullable()
                ->constrained('consultations')
                ->nullOnDelete();

            // 'audio_consulta', 'resultado_laboratorio', 'imagen_rx', 'otro'
            $table->string('tipo', 64);

            // Relative object path inside the bucket (never store a public URL here).
            $table->string('ruta_archivo', 2048);

            $table->string('nombre_original', 512);
            $table->string('mime_type', 255);
            $table->unsignedBigInteger('tamano_bytes');

            $table->timestamps();

            $table->index(['paciente_id', 'tipo']);
            $table->index(['consulta_id']);
            $table->index(['created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('archivos_medicos');
    }
};
