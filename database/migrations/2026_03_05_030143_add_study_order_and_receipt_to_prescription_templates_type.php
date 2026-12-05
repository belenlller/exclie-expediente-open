<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE prescription_templates MODIFY COLUMN type ENUM('prescription', 'insurance_report', 'study_order', 'receipt') DEFAULT 'prescription'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE prescription_templates MODIFY COLUMN type ENUM('prescription', 'insurance_report') DEFAULT 'prescription'");
    }
};
