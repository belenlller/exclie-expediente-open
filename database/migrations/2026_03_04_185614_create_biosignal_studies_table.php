<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biosignal_studies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('file_type', 10)->comment('edf, bdf, eeg, ecg');
            $table->string('specialty', 50)->default('general')->comment('neurologia, cardiologia, ginecologia, general');
            $table->string('original_filename');
            $table->string('disk', 20)->default('gcs');
            $table->string('storage_path')->comment('Ruta en el disco de almacenamiento');
            $table->string('status', 20)->default('pending')->comment('pending, processing, ready, failed');
            $table->longText('processed_data')->nullable()->comment('JSON con datos procesados (BiosignalResult)');
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->foreignId('uploaded_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['patient_id', 'file_type']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biosignal_studies');
    }
};
