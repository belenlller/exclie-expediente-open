<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('default_specialty_code', 50)->nullable()->after('active_specialties');
        });

        Schema::table('consultations', function (Blueprint $table) {
            $table->smallInteger('specialty_version')->default(1)->after('specialty_code');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('default_specialty_code');
        });

        Schema::table('consultations', function (Blueprint $table) {
            $table->dropColumn('specialty_version');
        });
    }
};
