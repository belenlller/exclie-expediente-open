<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_recipes', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_recipes', 'organization_id')) {
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
                $table->index(['organization_id', 'created_by_user_id']);
            }
            if (! Schema::hasColumn('nutrition_recipes', 'meal_type')) {
                $table->string('meal_type', 40)->nullable();
            }
            if (! Schema::hasColumn('nutrition_recipes', 'tags')) {
                $table->json('tags')->nullable();
            }
            if (! Schema::hasColumn('nutrition_recipes', 'is_active')) {
                $table->boolean('is_active')->default(true);
            }
        });

        DB::statement('UPDATE nutrition_recipes nr JOIN users u ON u.id = nr.created_by_user_id SET nr.organization_id = u.current_organization_id WHERE nr.organization_id IS NULL AND u.current_organization_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('nutrition_recipes', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_recipes', 'is_active')) {
                $table->dropColumn('is_active');
            }
            if (Schema::hasColumn('nutrition_recipes', 'tags')) {
                $table->dropColumn('tags');
            }
            if (Schema::hasColumn('nutrition_recipes', 'meal_type')) {
                $table->dropColumn('meal_type');
            }
            if (Schema::hasColumn('nutrition_recipes', 'organization_id')) {
                $table->dropConstrainedForeignId('organization_id');
            }
        });
    }
};
