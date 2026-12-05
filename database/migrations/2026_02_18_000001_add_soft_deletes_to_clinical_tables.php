<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NOM-004-SSA3-2012 Compliance: Soft deletes for all clinical entities.
 *
 * Clinical records must NEVER be physically deleted. This migration adds
 * the `deleted_at` column to all clinical tables that were missing it,
 * plus audit fields on `consultations` to track who deleted and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Tables that need softDeletes added
        $tables = [
            'consultation_prescriptions',
            'consultation_vaccines',
            'consultation_orders',
            'consultation_study_orders',
            'consultation_surgical_notes',
            'consultation_diagnoses',
            'consultation_diagnoses_cie11',
            'consultation_diagnoses_custom',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->softDeletes();
                });
            }
        }

        // Audit trail fields for consultation deletions (NOM-004 traceability)
        Schema::table('consultations', function (Blueprint $table) {
            $table->text('deleted_reason')->nullable()->after('deleted_at');
            $table->foreignId('deleted_by_user_id')->nullable()->after('deleted_reason')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        $tables = [
            'consultation_prescriptions',
            'consultation_vaccines',
            'consultation_orders',
            'consultation_study_orders',
            'consultation_surgical_notes',
            'consultation_diagnoses',
            'consultation_diagnoses_cie11',
            'consultation_diagnoses_custom',
        ];

        foreach ($tables as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropSoftDeletes();
                });
            }
        }

        Schema::table('consultations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deleted_by_user_id');
            $table->dropColumn('deleted_reason');
        });
    }
};
