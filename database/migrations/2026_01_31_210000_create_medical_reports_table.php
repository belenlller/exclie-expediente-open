<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('medical_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained()->onDelete('cascade');
            $table->foreignId('template_id')->constrained('prescription_templates')->onDelete('cascade');
            $table->json('external_data')->nullable()->comment('Datos manuales: póliza, siniestro, etc.');
            $table->timestamp('generated_at')->useCurrent();
            $table->timestamps();

            // Índices para búsquedas
            $table->index('consultation_id');
            $table->index('template_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('medical_reports');
    }
};
