<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('legacy_id')->nullable()->unique()->after('id');
            $table->string('legacy_username', 30)->nullable()->after('legacy_id');
            $table->index('legacy_username');
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->unsignedInteger('legacy_id')->nullable()->after('id');
            $table->index('legacy_id');
        });

        Schema::table('doctors', function (Blueprint $table) {
            $table->unsignedInteger('legacy_id')->nullable()->after('id');
            $table->index('legacy_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['legacy_username']);
            $table->dropUnique(['legacy_id']);
            $table->dropColumn(['legacy_id', 'legacy_username']);
        });

        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex(['legacy_id']);
            $table->dropColumn('legacy_id');
        });

        Schema::table('doctors', function (Blueprint $table) {
            $table->dropIndex(['legacy_id']);
            $table->dropColumn('legacy_id');
        });
    }
};
