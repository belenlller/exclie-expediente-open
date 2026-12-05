<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_recipe_items', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_recipe_items', 'portion_id')) {
                $table->foreignId('portion_id')->nullable()->constrained('nutrition_food_portions')->nullOnDelete();
                $table->index(['food_id', 'portion_id']);
            }
            if (! Schema::hasColumn('nutrition_recipe_items', 'grams')) {
                $table->decimal('grams', 10, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nutrition_recipe_items', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_recipe_items', 'grams')) {
                $table->dropColumn('grams');
            }
            if (Schema::hasColumn('nutrition_recipe_items', 'portion_id')) {
                $table->dropConstrainedForeignId('portion_id');
            }
        });
    }
};
