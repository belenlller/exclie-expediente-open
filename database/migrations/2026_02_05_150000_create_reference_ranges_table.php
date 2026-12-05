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
        Schema::create('reference_ranges', function (Blueprint $table) {
            $table->id();
            $table->string('vital_key')->index(); // e.g., 'glucose', 'bp_sys', 'bmi'
            $table->integer('age_min_months')->default(0);
            $table->integer('age_max_months')->default(1200); // 100 years by default
            $table->char('sex', 1)->default('*'); // 'M', 'F', '*'

            // Decimal for precise values
            $table->decimal('normal_min', 8, 2)->nullable();
            $table->decimal('normal_max', 8, 2)->nullable();
            $table->decimal('warn_min', 8, 2)->nullable();
            $table->decimal('warn_max', 8, 2)->nullable();
            $table->decimal('critical_min', 8, 2)->nullable();
            $table->decimal('critical_max', 8, 2)->nullable();

            $table->string('source')->nullable(); // e.g., 'OMS', 'CDC', 'AHA'
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reference_ranges');
    }
};
