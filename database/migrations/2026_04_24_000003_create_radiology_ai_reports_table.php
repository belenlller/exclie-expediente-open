<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('radiology_ai_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radiology_upload_id')
                ->constrained('radiology_uploads')
                ->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users');
            $table->string('requested_by_specialty', 100);

            $table->string('modality', 20);
            $table->string('body_part', 100);
            $table->text('clinical_context')->nullable();

            $table->json('report');
            $table->json('triage')->nullable();
            $table->enum('triage_level', ['urgent', 'review', 'normal'])->nullable();

            $table->string('ai_provider', 50);
            $table->string('ai_model', 100);
            $table->integer('ai_tokens_used')->default(0);
            $table->integer('ai_latency_ms')->default(0);

            $table->enum('status', ['preliminary', 'reviewed_by_radiologist', 'final'])
                ->default('preliminary');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['radiology_upload_id', 'status']);
            $table->index('triage_level');
            $table->index(['requested_by_user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radiology_ai_reports');
    }
};
