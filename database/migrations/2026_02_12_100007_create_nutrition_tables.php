<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Ingredientes / Alimentos ──
        Schema::create('nutrition_foods', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 160);
            $table->string('brand', 160)->nullable();
            $table->decimal('serving_size', 10, 2)->nullable();
            $table->string('serving_unit', 20)->nullable();
            $table->decimal('kcal', 10, 2)->default(0);
            $table->decimal('protein_g', 10, 2)->default(0);
            $table->decimal('carbs_g', 10, 2)->default(0);
            $table->decimal('fat_g', 10, 2)->default(0);
            $table->decimal('fiber_g', 10, 2)->default(0);
            $table->decimal('sodium_mg', 10, 2)->default(0);
            $table->json('tags')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        // ── Recetas / Platillos ──
        Schema::create('nutrition_recipes', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('name', 180);
            $table->text('instructions')->nullable();
            $table->decimal('portions', 10, 2)->default(1);
            $table->json('calculated_totals')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
        });

        Schema::create('nutrition_recipe_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('recipe_id')->constrained('nutrition_recipes')->cascadeOnDelete();
            $table->foreignId('food_id')->constrained('nutrition_foods')->cascadeOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 20)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->index(['recipe_id', 'food_id']);
        });

        // ── Planes semanales ──
        Schema::create('nutrition_plans', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 180);
            $table->decimal('target_kcal_daily', 10, 2)->nullable();
            $table->json('target_macros')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('nutrition_plan_days', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('plan_id')->constrained('nutrition_plans')->cascadeOnDelete();
            $table->date('day_date');
            $table->tinyInteger('day_of_week'); // 1=Mon..7=Sun
            $table->json('totals_cache')->nullable();
            $table->timestamps();

            $table->index(['plan_id', 'day_date']);
        });

        Schema::create('nutrition_plan_meals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('plan_day_id')->constrained('nutrition_plan_days')->cascadeOnDelete();
            $table->string('meal_code', 40); // breakfast, snack_am, lunch, snack_pm, dinner
            $table->time('scheduled_time')->nullable();
            $table->json('totals_cache')->nullable();
            $table->timestamps();
        });

        Schema::create('nutrition_plan_items', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('plan_meal_id')->constrained('nutrition_plan_meals')->cascadeOnDelete();
            $table->enum('item_type', ['recipe', 'food'])->default('recipe');
            $table->unsignedBigInteger('recipe_id')->nullable();
            $table->unsignedBigInteger('food_id')->nullable();
            $table->decimal('quantity', 10, 2)->nullable();
            $table->string('unit', 20)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->foreign('recipe_id')->references('id')->on('nutrition_recipes')->nullOnDelete();
            $table->foreign('food_id')->references('id')->on('nutrition_foods')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nutrition_plan_items');
        Schema::dropIfExists('nutrition_plan_meals');
        Schema::dropIfExists('nutrition_plan_days');
        Schema::dropIfExists('nutrition_plans');
        Schema::dropIfExists('nutrition_recipe_items');
        Schema::dropIfExists('nutrition_recipes');
        Schema::dropIfExists('nutrition_foods');
    }
};
