<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_plans', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('nutrition_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_templates', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nutrition_plans', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_plans', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('nutrition_templates', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_templates', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
