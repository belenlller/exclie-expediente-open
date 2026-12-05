<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aplicación de un cuestionario a un paciente, ligada a una Consultation.
 *
 * Guarda respuestas + puntos de inicio + puntaje BRUTO (calculado en el servidor por
 * QuestionnaireScorer) + recomendaciones. Frontera de licencia: solo brutos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->unique()
                ->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('questionnaire_instrument_id')
                ->constrained('questionnaire_instruments');
            $table->foreignId('patient_id')->constrained('patients');
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('created_by_user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->string('informant_name')->nullable();
            $table->string('informant_relationship')->nullable();
            $table->decimal('subject_age_years', 4, 1)->nullable();

            $table->json('start_items')->nullable();      // {subdomain_code: start_item}
            $table->json('responses')->nullable();         // {subdomain_code: {item_number: value}}
            $table->json('raw_scores')->nullable();         // bruto por subdominio/dominio + conducta (server)
            $table->json('recommendations')->nullable();    // {subdomain_code: texto, global: texto}
            $table->text('notes')->nullable();
            $table->timestamp('finalized_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('patient_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_applications');
    }
};
