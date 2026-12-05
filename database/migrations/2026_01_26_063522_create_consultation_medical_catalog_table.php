<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_medical_catalog', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('medical_catalog_id')->constrained('medical_catalogs')->cascadeOnDelete();
            $table->enum('diagnosis_type', ['PRIMARY', 'SECONDARY'])->default('SECONDARY');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['consultation_id', 'medical_catalog_id'], 'consultation_catalog_idx');
            $table->unique(['consultation_id', 'medical_catalog_id'], 'consultation_catalog_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_medical_catalog');
    }
};
