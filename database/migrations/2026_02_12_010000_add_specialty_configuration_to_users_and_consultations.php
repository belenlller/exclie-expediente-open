<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'active_specialties')) {
                $table->json('active_specialties')->nullable()->after('preferred_region');
            }
        });

        Schema::table('consultations', function (Blueprint $table) {
            if (! Schema::hasColumn('consultations', 'specialty_code')) {
                $table->string('specialty_code', 80)->nullable()->after('service_id');
            }

            if (! Schema::hasColumn('consultations', 'specialty_data')) {
                $table->json('specialty_data')->nullable()->after('physical_exam');
            }

            if (! Schema::hasColumn('consultations', 'specialty_visual_data')) {
                $table->json('specialty_visual_data')->nullable()->after('specialty_data');
            }
        });
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            if (Schema::hasColumn('consultations', 'specialty_visual_data')) {
                $table->dropColumn('specialty_visual_data');
            }

            if (Schema::hasColumn('consultations', 'specialty_data')) {
                $table->dropColumn('specialty_data');
            }

            if (Schema::hasColumn('consultations', 'specialty_code')) {
                $table->dropColumn('specialty_code');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'active_specialties')) {
                $table->dropColumn('active_specialties');
            }
        });
    }
};
