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
        Schema::create('patient_allergies', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();

            $table->enum('allergy_type', [
                'MEDICAMENTO',
                'ALIMENTO',
                'AMBIENTAL',
                'LATEX',
                'OTRO',
            ])->comment('Tipo de alergia');

            $table->string('allergen', 100)->comment('Nombre del alérgeno (ej: Penicilina, Maní, Polen, etc.)');

            $table->enum('severity', [
                'LEVE',
                'MODERADA',
                'GRAVE',
                'ANAFILAXIA',
            ])->default('LEVE')->comment('Severidad de la reacción alérgica');

            $table->text('reaction_description')->nullable()
                ->comment('Descripción detallada de la reacción alérgica (síntomas, manifestaciones)');

            $table->date('first_reaction_date')->nullable()
                ->comment('Fecha de la primera reacción alérgica conocida');

            $table->boolean('is_active')->default(true)
                ->comment('Indica si la alergia sigue activa o ya fue superada');

            $table->text('notes')->nullable()
                ->comment('Notas adicionales sobre la alergia');

            $table->foreignId('created_by_user_id')->nullable()
                ->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            // Índices para optimizar búsquedas
            $table->index(['patient_id', 'is_active'], 'idx_patient_allergies_patient_active');
            $table->index(['organization_id', 'allergy_type'], 'idx_patient_allergies_org_type');
            $table->index('allergen', 'idx_patient_allergies_allergen');
            $table->index('severity', 'idx_patient_allergies_severity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_allergies');
    }
};
