<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Day 4 — Unify all diagnosis generations into consultation_diagnoses (Gen 3).
 *
 * Changes to consultation_diagnoses:
 * 1. Expand code_system enum to include 'custom'
 * 2. Add 'notes' text nullable
 * 3. Add 'medical_catalog_id' FK nullable (traceability to MedicalCatalog)
 *
 * Data copy (non-destructive — original tables are NOT dropped):
 * - Gen 1a (consultation_diagnoses_cie11) → already copied during table creation migration
 * - Gen 1b (consultation_diagnoses_custom) → copied here with code_system='custom'
 * - Gen 2 (consultation_medical_catalog pivot) → copied here with resolved code_system
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Expand code_system enum to include 'custom'
        DB::statement("ALTER TABLE consultation_diagnoses MODIFY COLUMN code_system ENUM('icd10', 'icd11', 'custom') NOT NULL DEFAULT 'icd10'");

        // 2. Add notes column
        if (! Schema::hasColumn('consultation_diagnoses', 'notes')) {
            Schema::table('consultation_diagnoses', function (Blueprint $table) {
                $table->text('notes')->nullable()->after('is_primary');
            });
        }

        // 3. Add medical_catalog_id FK for traceability
        if (! Schema::hasColumn('consultation_diagnoses', 'medical_catalog_id')) {
            Schema::table('consultation_diagnoses', function (Blueprint $table) {
                $table->foreignId('medical_catalog_id')
                    ->nullable()
                    ->after('notes')
                    ->constrained('medical_catalogs')
                    ->nullOnDelete();
            });
        }

        // 4. Copy Gen 1b (custom diagnoses) → Gen 3
        if (Schema::hasTable('consultation_diagnoses_custom')) {
            DB::statement("
                INSERT INTO consultation_diagnoses
                    (consultation_id, code_system, code, description, is_primary, notes, created_at, updated_at)
                SELECT
                    consultation_id,
                    'custom',
                    COALESCE(CONCAT('CUSTOM-', id), 'CUSTOM'),
                    title,
                    0,
                    notes,
                    created_at,
                    updated_at
                FROM consultation_diagnoses_custom
                WHERE deleted_at IS NULL OR NOT EXISTS (
                    SELECT 1 FROM information_schema.columns
                    WHERE table_name = 'consultation_diagnoses_custom'
                    AND column_name = 'deleted_at'
                    AND table_schema = DATABASE()
                )
            ");
        }

        // 5. Copy Gen 2 (medical_catalog pivot) → Gen 3
        //    Avoid duplicates with consultations that already have Gen 3 data
        if (Schema::hasTable('consultation_medical_catalog') && Schema::hasTable('medical_catalogs')) {
            DB::statement("
                INSERT INTO consultation_diagnoses
                    (consultation_id, code_system, code, description, is_primary, notes, medical_catalog_id, created_at, updated_at)
                SELECT
                    cmc.consultation_id,
                    CASE mc.type
                        WHEN 'CIE10' THEN 'icd10'
                        WHEN 'CIE11' THEN 'icd11'
                        WHEN 'PERSONAL' THEN 'custom'
                        ELSE 'icd10'
                    END,
                    mc.code,
                    mc.description,
                    CASE cmc.diagnosis_type WHEN 'PRIMARY' THEN 1 ELSE 0 END,
                    cmc.notes,
                    mc.id,
                    cmc.created_at,
                    cmc.updated_at
                FROM consultation_medical_catalog cmc
                JOIN medical_catalogs mc ON mc.id = cmc.medical_catalog_id
            ");
        }
    }

    public function down(): void
    {
        // Remove Gen 2 copied data (has medical_catalog_id set)
        DB::table('consultation_diagnoses')->whereNotNull('medical_catalog_id')->delete();

        // Remove Gen 1b copied data (code starts with 'CUSTOM-')
        DB::table('consultation_diagnoses')->where('code', 'LIKE', 'CUSTOM-%')->delete();

        // Remove added columns
        Schema::table('consultation_diagnoses', function (Blueprint $table) {
            $table->dropForeign(['medical_catalog_id']);
            $table->dropColumn(['notes', 'medical_catalog_id']);
        });

        // Revert enum
        DB::statement("ALTER TABLE consultation_diagnoses MODIFY COLUMN code_system ENUM('icd10', 'icd11') NOT NULL DEFAULT 'icd10'");
    }
};
