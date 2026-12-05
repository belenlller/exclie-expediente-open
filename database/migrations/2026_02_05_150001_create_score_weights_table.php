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
        Schema::create('score_weights', function (Blueprint $table) {
            $table->id();
            $table->string('system')->index(); // e.g., 'metabolic', 'respiratory'
            $table->string('vital_key'); // e.g., 'bmi', 'glucose'
            $table->decimal('weight', 5, 4); // e.g., 0.6000
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('score_weights');
    }
};
