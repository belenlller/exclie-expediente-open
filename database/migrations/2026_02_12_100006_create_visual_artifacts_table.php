<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visual_artifacts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->nullOnDelete();
            $table->string('specialty_code', 50)->index();
            $table->string('artifact_type', 80);
            $table->json('payload');
            $table->unsignedBigInteger('preview_media_id')->nullable();
            $table->timestamps();

            $table->foreign('preview_media_id')->references('id')->on('clinical_media')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visual_artifacts');
    }
};
