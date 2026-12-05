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
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'is_onboarding_complete')) {
                $table->boolean('is_onboarding_complete')->default(false);
            }
            // Ensure phone exists (it usually does in default Laravel, but user reported it might be missing or useful for doctor sync)
            if (! Schema::hasColumn('users', 'phone')) {
                $table->string('phone')->nullable();
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // We won't drop phone in case it was there before, but we drop our flag
            if (Schema::hasColumn('users', 'is_onboarding_complete')) {
                $table->dropColumn('is_onboarding_complete');
            }
        });
    }
};
