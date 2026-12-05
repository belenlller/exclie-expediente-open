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
        if (Schema::hasTable('reference_ranges')) {
            return;
        }

        Schema::create('reference_ranges', function (Blueprint $table) {
            $table->id();
            $table->string('vital_key'); // 'glucose', 'bp_sys', etc.
            $table->integer('age_min_months')->default(0);
            $table->integer('age_max_months')->default(1200); // 100 years
            $table->char('sex', 1)->default('*'); // 'M', 'F', '*'

            $table->decimal('normal_min', 8, 2)->nullable();
            $table->decimal('normal_max', 8, 2)->nullable();

            $table->decimal('warn_min', 8, 2)->nullable(); // Yellow zone start
            $table->decimal('warn_max', 8, 2)->nullable(); // Yellow zone end

            $table->decimal('critical_min', 8, 2)->nullable(); // Red zone below
            $table->decimal('critical_max', 8, 2)->nullable(); // Red zone above

            $table->string('unit')->nullable();
            $table->text('notes')->nullable();
            $table->string('source')->nullable(); // 'WHO', 'CDC', 'Internal'

            $table->timestamps();

            $table->index(['vital_key', 'sex']);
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
