<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('voice_generated_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voice_session_id')
                ->constrained('voice_dictation_sessions')
                ->cascadeOnDelete();

            $table->enum('document_type', [
                'soap_note', 'prescription', 'patient_indications',
                'study_request', 'disability_certificate', 'referral',
            ]);
            $table->json('content');
            $table->json('original_ai_content')->nullable();
            $table->boolean('was_edited_by_doctor')->default(false);
            $table->boolean('signed_by_doctor')->default(false);
            $table->timestamp('signed_at')->nullable();

            $table->string('pdf_gcs_uri', 500)->nullable();

            $table->timestamps();

            $table->index(['voice_session_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voice_generated_documents');
    }
};
