<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultation_vaccines', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->string('vaccine_name', 100);
            $table->string('dose_type', 50); // 1ra, 2da, 3ra, Refuerzo, etc.
            $table->date('application_date');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('consultation_id');
            $table->index(['vaccine_name', 'application_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_vaccines');
    }
};
