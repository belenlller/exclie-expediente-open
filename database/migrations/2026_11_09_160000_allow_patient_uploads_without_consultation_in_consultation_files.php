<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal fase 1 (2026-11-09): el paciente puede subir un documento sin atarlo a una consulta.
 *
 * Aditiva: agrega `patient_id` (nulo en todas las filas existentes, que siguen ligadas por su consulta) y permite
 * `consultation_id` nulo. No borra, renombra ni reescribe datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_files', function (Blueprint $table) {
            if (! Schema::hasColumn('consultation_files', 'patient_id')) {
                $table->foreignId('patient_id')->nullable()->after('consultation_id')
                    ->constrained('patients')->cascadeOnDelete()
                    ->comment('Expediente dueño cuando el archivo no pertenece a una consulta (subidas del paciente)');
            }
        });

        Schema::table('consultation_files', function (Blueprint $table) {
            $table->unsignedBigInteger('consultation_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // `consultation_id` se queda nulo-permitido: volverlo obligatorio fallaría (o exigiría borrar) si ya hay
        // archivos del paciente sin consulta. Solo se retira la columna nueva.
        Schema::table('consultation_files', function (Blueprint $table) {
            if (Schema::hasColumn('consultation_files', 'patient_id')) {
                $table->dropConstrainedForeignId('patient_id');
            }
        });
    }
};
