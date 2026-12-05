<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calidad del dato (auditoría 2026-10-02): solo 0.6 % de los pacientes tenía alergias registradas.
 * Estado explícito de alergias con procedencia (quién, en qué consulta, cuándo) — NOM-004.
 * Solo aditiva: columnas NULL sin FK en patients/consultations (tablas grandes en PROD; ADD COLUMN
 * NULL al final es instantáneo en MariaDB 10.11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'allergy_status')) {
                // 'denied' (niega alergias) | 'present' (tiene alergias) | NULL (no interrogado)
                $table->string('allergy_status', 20)->nullable();
                $table->unsignedBigInteger('allergy_status_recorded_by_user_id')->nullable();
                $table->unsignedBigInteger('allergy_status_consultation_id')->nullable();
                $table->timestamp('allergy_status_recorded_at')->nullable();
            }
        });

        Schema::table('consultations', function (Blueprint $table) {
            if (! Schema::hasColumn('consultations', 'allergy_status')) {
                // Lo que se declaró en ESTA consulta (snapshot clínico): 'denied' | 'present' | NULL
                $table->string('allergy_status', 20)->nullable();
            }
        });

        Schema::table('patient_allergies', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_allergies', 'consultation_id')) {
                $table->unsignedBigInteger('consultation_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('patient_allergies', function (Blueprint $table) {
            $table->dropIndex(['consultation_id']);
            $table->dropColumn('consultation_id');
        });
        Schema::table('consultations', function (Blueprint $table) {
            $table->dropColumn('allergy_status');
        });
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(['allergy_status', 'allergy_status_recorded_by_user_id', 'allergy_status_consultation_id', 'allergy_status_recorded_at']);
        });
    }
};
