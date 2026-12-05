<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aditiva: motivo del soft delete y, si el paciente se fusionó con otro, a cuál.
 * Ambas columnas nulas al final de la tabla (MariaDB 10.11: ADD COLUMN instantáneo).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'deleted_reason')) {
                $table->text('deleted_reason')->nullable();
            }
            if (! Schema::hasColumn('patients', 'merged_into_patient_id')) {
                $table->unsignedBigInteger('merged_into_patient_id')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['merged_into_patient_id']);
            $table->dropColumn(['deleted_reason', 'merged_into_patient_id']);
        });
    }
};
