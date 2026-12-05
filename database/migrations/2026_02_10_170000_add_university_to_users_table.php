<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Used by ProfileUpdateRequest/ProfileController. Some DBs were missing it.
            if (! Schema::hasColumn('users', 'university')) {
                $table->string('university', 255)->nullable()->after('ssa_registry');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'university')) {
                $table->dropColumn('university');
            }
        });
    }
};
