<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cumplimiento 2026 · Fase 4: procedencia de lo que el médico confirma a
 * partir de un borrador de IA (consultas, recetas, antecedentes, órdenes,
 * informes de radiología). Append-only: se registra al confirmar y no se
 * edita. Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ai_provenance')) {
            return;
        }

        Schema::create('ai_provenance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->index();
            $table->foreignId('patient_id')->nullable()->index();
            $table->morphs('subject');                       // Consultation, PatientAntecedent, RadiologyReport…
            $table->string('kind', 40);                      // consultation, prescriptions, antecedent, study_orders, radiology_report
            $table->string('ai_model', 80)->nullable();
            $table->string('ai_provider', 40)->nullable();   // anthropic-direct, vertex-anthropic, vertex-gemini, vertex-medgemma
            $table->string('source', 40)->default('residente');
            $table->string('conversation_id', 64)->nullable();
            $table->foreignId('confirmed_by_user_id')->nullable()->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_provenance');
    }
};
