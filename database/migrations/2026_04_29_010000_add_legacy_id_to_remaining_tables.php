<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patient_antecedents', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_antecedents', 'legacy_id')) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->index('legacy_id');
            }
        });

        Schema::table('consultation_diagnoses', function (Blueprint $table) {
            if (! Schema::hasColumn('consultation_diagnoses', 'legacy_consulta_id')) {
                $table->unsignedInteger('legacy_consulta_id')->nullable()->after('id');
                $table->unsignedInteger('legacy_diagnostico_id')->nullable()->after('legacy_consulta_id');
                $table->index('legacy_consulta_id');
            }
        });

        Schema::table('doctor_patient', function (Blueprint $table) {
            if (! Schema::hasColumn('doctor_patient', 'legacy_origin')) {
                $table->string('legacy_origin', 30)->nullable()->after('id');
                $table->index('legacy_origin');
            }
        });
    }

    public function down(): void
    {
        Schema::table('patient_antecedents', function (Blueprint $table) {
            $table->dropIndex(['legacy_id']);
            $table->dropColumn('legacy_id');
        });
        Schema::table('consultation_diagnoses', function (Blueprint $table) {
            $table->dropIndex(['legacy_consulta_id']);
            $table->dropColumn(['legacy_consulta_id', 'legacy_diagnostico_id']);
        });
        Schema::table('doctor_patient', function (Blueprint $table) {
            $table->dropIndex(['legacy_origin']);
            $table->dropColumn('legacy_origin');
        });
    }
};
