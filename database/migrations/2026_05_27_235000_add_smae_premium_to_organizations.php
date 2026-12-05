<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'smae_premium_enabled')) {
                $table->boolean('smae_premium_enabled')->default(false)->after('diets_enabled');
            }
            if (! Schema::hasColumn('organizations', 'smae_premium_requested_at')) {
                $table->timestamp('smae_premium_requested_at')->nullable()->after('smae_premium_enabled');
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (Schema::hasColumn('organizations', 'smae_premium_requested_at')) {
                $table->dropColumn('smae_premium_requested_at');
            }
            if (Schema::hasColumn('organizations', 'smae_premium_enabled')) {
                $table->dropColumn('smae_premium_enabled');
            }
        });
    }
};
