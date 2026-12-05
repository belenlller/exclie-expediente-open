<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('psychology_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->comment('Psicólogo que realiza la nota');
            $table->dateTime('consultation_date');
            $table->text('subjective'); // S - Subjetivo (Motivo de consulta, Padecimiento actual)
            $table->text('objective'); // O - Objetivo (Observación, Examen mental)
            $table->text('assessment'); // A - Análisis/Diagnóstico (Criterios CIE-11/DSM-5)
            $table->text('plan'); // P - Plan de tratamiento
            $table->boolean('confidential_alert')->default(false)->comment('Indicador de datos altamente sensibles');
            $table->string('status')->default('draft')->comment('draft, finalized');
            $table->timestamp('finalized_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('psychology_notes');
    }
};
