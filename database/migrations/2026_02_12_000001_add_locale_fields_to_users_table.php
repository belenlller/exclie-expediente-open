<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'preferred_language')) {
                $table->string('preferred_language', 10)->default('es')->after('is_active');
            }
            if (! Schema::hasColumn('users', 'preferred_region')) {
                $table->string('preferred_region', 5)->default('MX')->after('preferred_language');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['preferred_language', 'preferred_region']);
        });
    }
};
