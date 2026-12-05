<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biosignal_channel_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            // Tipo de señal al que aplica la plantilla (mismo vocabulario que
            // biosignal_studies.specialty). Un EEG no comparte canales con un ECG,
            // así que las plantillas se filtran por este campo en el visor.
            $table->string('signal_type', 50)->comment('neurologia, cardiologia, ginecologia, general');
            // Compartida con toda la organización. Cualquier médico de la org puede
            // crear/editar/borrar las compartidas (decisión de producto 2026-07-13).
            $table->boolean('is_shared')->default(false);
            // Lista de nombres de canales visibles: ["Fp1-A1","O2-A2",...]
            $table->json('channels');
            // Estado de filtros y escala del visor: { enabled:{lowpass,highpass,notch},
            // values:{lowpass,highpass,notch}, sensitivity }
            $table->json('filters')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['organization_id', 'signal_type', 'is_shared'], 'bct_org_type_shared_idx');
            $table->index(['user_id', 'signal_type'], 'bct_user_type_idx');
        });

        // Auto-detección real: cuando el médico elige "Auto-detectar" guardamos NULL
        // y el job resuelve la especialidad por los nombres de canales del archivo.
        // Antes la columna era NOT NULL con default 'general', lo que impedía
        // distinguir "elección explícita" de "pendiente de detectar".
        Schema::table('biosignal_studies', function (Blueprint $table) {
            $table->string('specialty', 50)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('biosignal_studies', function (Blueprint $table) {
            $table->string('specialty', 50)->default('general')->change();
        });

        Schema::dropIfExists('biosignal_channel_templates');
    }
};
