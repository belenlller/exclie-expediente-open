<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('radiology_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained();
            $table->foreignId('patient_id')->constrained();
            $table->unsignedBigInteger('radiology_upload_id')->nullable();
            $table->unsignedBigInteger('stored_file_id')->nullable();
            $table->string('study_instance_uid')->nullable();
            $table->enum('generated_by', ['ai', 'manual'])->default('manual');
            $table->string('ai_model')->nullable();
            $table->string('ai_prompt_version')->nullable();
            $table->enum('status', ['draft', 'reviewed', 'signed', 'amended'])->default('draft');
            $table->string('modality', 10)->nullable();
            $table->string('body_part')->nullable();
            $table->text('technique_text')->nullable();
            $table->text('clinical_info')->nullable();
            $table->text('comparison_text')->nullable();
            $table->text('findings_text')->nullable();
            $table->text('impression_text')->nullable();
            $table->json('ai_raw_response')->nullable();
            $table->json('ai_confidence')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users');
            $table->foreignId('signed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['patient_id', 'status']);
            $table->index('study_instance_uid');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radiology_reports');
    }
};
