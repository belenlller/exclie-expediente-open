<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('invitations', 'temporary_password')) {
            Schema::table('invitations', function (Blueprint $table) {
                $table->text('temporary_password')->nullable()->after('role_assigned');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('invitations', 'temporary_password')) {
            Schema::table('invitations', function (Blueprint $table) {
                $table->dropColumn('temporary_password');
            });
        }
    }
};
