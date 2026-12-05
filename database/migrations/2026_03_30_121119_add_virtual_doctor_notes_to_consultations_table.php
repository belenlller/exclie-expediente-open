<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->text('virtual_doctor_notes')->nullable()->after('plan');
        });

        // Clean leading dashes from diagnosis descriptions in all tables
        DB::statement("UPDATE consultation_diagnoses SET description = TRIM(REGEXP_REPLACE(description, '^[\\- ]+', '')) WHERE description REGEXP '^[- ]+'");
        DB::statement("UPDATE consultation_diagnoses_cie11 SET cie11_title = TRIM(REGEXP_REPLACE(cie11_title, '^[\\- ]+', '')) WHERE cie11_title REGEXP '^[- ]+'");
        DB::statement("UPDATE medical_catalogs SET description = TRIM(REGEXP_REPLACE(description, '^[\\- ]+', '')) WHERE description REGEXP '^[- ]+'");
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->dropColumn('virtual_doctor_notes');
        });
    }
};
