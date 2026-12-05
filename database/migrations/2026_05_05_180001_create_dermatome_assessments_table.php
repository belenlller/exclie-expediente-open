<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dermatome_assessments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('users');
            $table->foreignId('organization_id')->constrained();

            $table->enum('figure', ['female', 'male'])->nullable();
            $table->string('event_label', 255);

            $table->json('pencil_layers')->nullable();
            $table->string('snapshot_url', 512)->nullable();
            $table->unsignedSmallInteger('snapshot_width')->nullable();
            $table->unsignedSmallInteger('snapshot_height')->nullable();

            $table->boolean('immutable')->default(false);
            $table->timestamp('signed_at')->nullable();
            $table->foreignId('signed_by')->nullable()->constrained('users');

            $table->text('notes')->nullable();

            // Legacy v1 import (Dr. Arellanes, 2,160 PNGs históricos)
            $table->string('source_type', 32)->default('native');  // native | legacy_v1
            $table->string('legacy_filename', 255)->nullable();
            $table->unsignedBigInteger('legacy_consultation_id')->nullable();
            $table->foreignId('consultation_image_id')->nullable()->constrained('consultation_images')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['consultation_id', 'created_at']);
            $table->index(['doctor_id', 'created_at']);
            $table->index('legacy_consultation_id');
            $table->index('source_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dermatome_assessments');
    }
};
