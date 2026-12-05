<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_insurance_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('aseguradora_key', 20);
            $table->string('aseguradora_name', 100);
            $table->string('pdf_path');
            $table->string('pdf_filename');
            $table->unsignedInteger('fields_total')->default(0);
            $table->unsignedInteger('fields_filled')->default(0);
            $table->string('ai_model', 50)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->timestamps();

            $table->index(['consultation_id', 'aseguradora_key'], 'cir_consultation_aseg_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_insurance_reports');
    }
};
