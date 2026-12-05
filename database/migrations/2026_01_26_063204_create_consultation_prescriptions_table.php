<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_prescriptions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->string('medication', 255);
            $table->string('dosage', 100)->nullable();
            $table->string('frequency', 100)->nullable();
            $table->string('duration', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('consultation_id');
            $table->index('medication'); // For autocomplete suggestions
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_prescriptions');
    }
};
