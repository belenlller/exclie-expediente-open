<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_foods', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_foods', 'organization_id')) {
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
                $table->index(['organization_id', 'is_active']);
            }
            if (! Schema::hasColumn('nutrition_foods', 'family')) {
                $table->string('family', 60)->nullable();
            }
            if (! Schema::hasColumn('nutrition_foods', 'synonyms')) {
                $table->json('synonyms')->nullable();
            }
        });

        DB::statement('UPDATE nutrition_foods nf JOIN users u ON u.id = nf.created_by_user_id SET nf.organization_id = u.current_organization_id WHERE nf.organization_id IS NULL AND u.current_organization_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('nutrition_foods', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_foods', 'synonyms')) {
                $table->dropColumn('synonyms');
            }
            if (Schema::hasColumn('nutrition_foods', 'family')) {
                $table->dropColumn('family');
            }
            if (Schema::hasColumn('nutrition_foods', 'organization_id')) {
                $table->dropConstrainedForeignId('organization_id');
            }
        });
    }
};
