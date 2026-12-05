<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_diagnoses', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->enum('code_system', ['icd10', 'icd11'])->default('icd10');
            $table->string('code', 20)->index();
            $table->string('description', 255)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            $table->index(['consultation_id', 'code', 'code_system'], 'cd_consult_code_system_idx');
        });

        // Migrate existing CIE-11 data to the unified table (non-destructive)
        if (Schema::hasTable('consultation_diagnoses_cie11')) {
            DB::statement("
                INSERT INTO consultation_diagnoses (consultation_id, code_system, code, description, is_primary, created_at, updated_at)
                SELECT consultation_id, 'icd11', cie11_code, cie11_title, is_primary, created_at, updated_at
                FROM consultation_diagnoses_cie11
            ");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_diagnoses');
    }
};
