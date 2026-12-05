<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nutrition_food_portions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('food_id')->constrained('nutrition_foods')->cascadeOnDelete();
            $table->string('label', 120);
            $table->decimal('qty', 10, 3)->default(1);
            $table->string('unit', 20)->nullable();
            $table->decimal('grams_equivalent', 10, 2);
            $table->boolean('is_default')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['food_id', 'is_default']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_food_portions');
    }
};
