<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('voice_dictation_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('session_uuid')->unique();
            $table->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_user_id')->constrained('users')->cascadeOnDelete();

            $table->string('audio_gcs_uri', 500);
            $table->integer('audio_duration_seconds')->nullable();
            $table->string('audio_mime_type', 50)->default('audio/webm');

            $table->longText('transcription_raw');
            $table->longText('transcription_corrected')->nullable();

            $table->string('ai_provider', 50);
            $table->string('ai_model', 100);
            $table->integer('ai_tokens_used')->default(0);
            $table->integer('ai_latency_ms')->default(0);
            $table->json('ai_alerts')->nullable();
            $table->decimal('ai_confidence', 3, 2)->nullable();

            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'reviewed', 'signed'])
                ->default('pending');
            $table->text('error_message')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['doctor_user_id', 'created_at']);
            $table->index('consultation_id');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voice_dictation_sessions');
    }
};
