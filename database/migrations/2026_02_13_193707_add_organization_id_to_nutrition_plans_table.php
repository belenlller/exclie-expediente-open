<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nutrition_plans', function (Blueprint $table) {
            if (! Schema::hasColumn('nutrition_plans', 'organization_id')) {
                $table->foreignId('organization_id')->nullable()->constrained('organizations')->cascadeOnDelete();
                $table->index(['organization_id', 'patient_id']);
            }
        });

        DB::statement('UPDATE nutrition_plans np JOIN patients p ON p.id = np.patient_id SET np.organization_id = p.organization_id WHERE np.organization_id IS NULL AND p.organization_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::table('nutrition_plans', function (Blueprint $table) {
            if (Schema::hasColumn('nutrition_plans', 'organization_id')) {
                $table->dropConstrainedForeignId('organization_id');
            }
        });
    }
};
