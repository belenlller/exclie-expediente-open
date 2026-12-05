<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Aditiva. Un adjunto que el médico sube a una consulta es interno hasta que él decida mostrarlo: el portal
     * del paciente solo lista y sirve los archivos con patient_visible = true (y los que subió el propio paciente).
     * Por defecto false: los adjuntos que ya existen dejan de verse en el portal hasta que se marquen.
     */
    public function up(): void
    {
        if (Schema::hasColumn('consultation_files', 'patient_visible')) {
            return;
        }

        Schema::table('consultation_files', function (Blueprint $table) {
            $table->boolean('patient_visible')
                ->default(false)
                ->after('uploaded_by_patient')
                ->comment('El médico decidió mostrar este adjunto al paciente en su portal');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('consultation_files', 'patient_visible')) {
            Schema::table('consultation_files', function (Blueprint $table) {
                $table->dropColumn('patient_visible');
            });
        }
    }
};
