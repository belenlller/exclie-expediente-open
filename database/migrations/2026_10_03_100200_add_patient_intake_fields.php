<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cuestionario de entrada del paciente (historia clínica capturada por él).
 * Solo aditiva:
 * - patients.no_known_allergies: el paciente declaró "No tengo alergias conocidas"
 *   (NULL = no se ha preguntado).
 * - patients.intake_progress (JSON): pasos completados y banderas del cuestionario.
 * - patients.intake_completed_at / intake_updated_at.
 * - patient_antecedents.source / patient_allergies.source: procedencia del dato
 *   ('patient_intake' = capturado por el paciente; NULL = capturado por personal clínico).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'no_known_allergies')) {
                $table->boolean('no_known_allergies')->nullable();
            }
            if (! Schema::hasColumn('patients', 'intake_progress')) {
                $table->json('intake_progress')->nullable();
            }
            if (! Schema::hasColumn('patients', 'intake_completed_at')) {
                $table->timestamp('intake_completed_at')->nullable();
            }
            if (! Schema::hasColumn('patients', 'intake_updated_at')) {
                $table->timestamp('intake_updated_at')->nullable();
            }
        });

        foreach (['patient_antecedents', 'patient_allergies'] as $tableName) {
            if (! Schema::hasColumn($tableName, 'source')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('source', 30)->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            foreach (['no_known_allergies', 'intake_progress', 'intake_completed_at', 'intake_updated_at'] as $col) {
                if (Schema::hasColumn('patients', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        foreach (['patient_antecedents', 'patient_allergies'] as $tableName) {
            if (Schema::hasColumn($tableName, 'source')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->dropColumn('source');
                });
            }
        }
    }
};
