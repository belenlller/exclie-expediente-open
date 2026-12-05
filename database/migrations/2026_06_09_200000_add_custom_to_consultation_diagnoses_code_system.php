<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * mapCodeSystem() devuelve 'custom' para diagnósticos PERSONAL, pero el ENUM
     * solo aceptaba icd10/icd11 — en MariaDB strict el insert fallaba.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE consultation_diagnoses MODIFY code_system ENUM('icd10', 'icd11', 'custom') NOT NULL DEFAULT 'icd10'");
    }

    public function down(): void
    {
        DB::statement("UPDATE consultation_diagnoses SET code_system = 'icd10' WHERE code_system = 'custom'");
        DB::statement("ALTER TABLE consultation_diagnoses MODIFY code_system ENUM('icd10', 'icd11') NOT NULL DEFAULT 'icd10'");
    }
};
