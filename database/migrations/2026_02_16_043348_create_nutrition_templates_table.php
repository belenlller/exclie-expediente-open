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
        Schema::create('nutrition_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            // Template metadata
            $table->string('name'); // e.g., "Post-Qx Soft Diet", "7-Day Balanced"
            $table->text('description')->nullable();
            $table->boolean('is_public')->default(false); // Share with entire org
            $table->integer('duration_days')->default(7); // 1, 3, 7, 14, 30 days

            // Nutritional targets (optional)
            $table->unsignedInteger('target_kcal_daily')->nullable();
            $table->json('target_macros')->nullable(); // {protein_g, carbs_g, fat_g}

            // Tags for categorization
            $table->json('tags')->nullable(); // ["post-surgery", "diabetes", "weight-loss"]

            // Usage statistics
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamp('last_used_at')->nullable();

            $table->timestamps();

            // Indexes
            $table->index(['organization_id', 'is_public']);
            $table->index('created_by_user_id');
        });

        // Template days (similar structure to nutrition_plan_days)
        Schema::create('nutrition_template_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_id')->constrained('nutrition_templates')->cascadeOnDelete();
            $table->unsignedTinyInteger('day_number'); // 1-30
            $table->string('day_label')->nullable(); // "Día 1 - Post-Op", "Martes"
            $table->timestamps();

            $table->index('template_id');
        });

        // Template meals (similar structure to nutrition_plan_meals)
        Schema::create('nutrition_template_meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_day_id')->constrained('nutrition_template_days')->cascadeOnDelete();
            $table->string('meal_code'); // desayuno, colacion1, comida, etc.
            $table->time('scheduled_time')->nullable();
            $table->json('totals_cache')->nullable(); // Pre-calculated totals
            $table->timestamps();

            $table->index('template_day_id');
        });

        // Template meal items (references to recipes/foods)
        Schema::create('nutrition_template_meal_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('template_meal_id')->constrained('nutrition_template_meals')->cascadeOnDelete();
            $table->string('item_type'); // 'food' or 'recipe'
            $table->foreignId('food_id')->nullable()->constrained('nutrition_foods')->nullOnDelete();
            $table->foreignId('recipe_id')->nullable()->constrained('nutrition_recipes')->nullOnDelete();
            $table->decimal('quantity', 10, 2);
            $table->string('unit', 50)->default('g');
            $table->timestamps();

            $table->index('template_meal_id');
            $table->index(['food_id', 'recipe_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('nutrition_template_meal_items');
        Schema::dropIfExists('nutrition_template_meals');
        Schema::dropIfExists('nutrition_template_days');
        Schema::dropIfExists('nutrition_templates');
    }
};
