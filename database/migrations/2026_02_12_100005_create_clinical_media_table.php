<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_media', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->nullOnDelete();
            $table->string('specialty_code', 50)->nullable()->index();
            $table->enum('media_type', ['photo', 'document', 'ecg', 'other'])->default('photo');
            $table->enum('context', ['before', 'after', 'baseline', 'followup', 'evidence', 'unknown'])->default('unknown');
            $table->string('body_region', 80)->nullable();
            $table->text('notes')->nullable();
            $table->string('disk', 40)->default('public');
            $table->string('path', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->dateTime('taken_at')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index('patient_id');
            $table->index('consultation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_media');
    }
};
