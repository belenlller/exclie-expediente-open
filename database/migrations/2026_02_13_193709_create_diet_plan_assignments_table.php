<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('diet_plan_assignments')) {
            Schema::create('diet_plan_assignments', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
                $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
                $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('template_id')->nullable();
                $table->json('snapshot');
                $table->json('shopping_list')->nullable();
                $table->foreignId('consultation_file_id')->nullable()->constrained('consultation_files')->nullOnDelete();
                $table->timestamp('assigned_at');
                $table->timestamps();

                $table->index(['consultation_id', 'patient_id']);
                $table->index(['template_id']);
            });
        }

        // Add FK to templates if missing (previous failed migration could have created table without this FK).
        try {
            DB::statement('ALTER TABLE diet_plan_assignments ADD CONSTRAINT diet_plan_assignments_template_id_foreign FOREIGN KEY (template_id) REFERENCES diet_plan_templates(id) ON DELETE SET NULL');
        } catch (Throwable $e) {
            // Ignore if constraint already exists.
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diet_plan_assignments');
    }
};
