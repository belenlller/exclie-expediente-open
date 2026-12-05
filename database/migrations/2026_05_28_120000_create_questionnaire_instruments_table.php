<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo del motor de cuestionarios clínicos — raíz (patrón Template).
 *
 * Frontera de licencia: el motor calcula SOLO puntaje bruto por subdominio.
 * No se almacenan ni calculan normas (escala/estándar/percentil/edad-equivalente/GSV).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_instruments', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();              // p.ej. demo_adaptativo
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->string('version')->nullable();         // "3"
            $table->string('form')->nullable();            // caregiver | interview | teacher
            $table->string('language', 16)->default('es-MX');
            $table->string('source')->nullable();
            $table->string('license_boundary')->default('raw_scores_only');

            // Metadata de scoring del instrumento
            $table->unsignedTinyInteger('basal_pre_start_value')->default(2);
            $table->boolean('basal_pre_start_pending_validation')->default(true);
            $table->unsignedTinyInteger('ceiling_consecutive_zeros')->default(5);

            $table->json('metadata')->nullable();          // labels de escalas, notas, license_note
            $table->boolean('is_active')->default(true);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_instruments');
    }
};
