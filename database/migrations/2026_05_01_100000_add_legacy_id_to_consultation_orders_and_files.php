<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('consultation_orders', 'legacy_id')) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->index('legacy_id');
            }
        });

        Schema::table('consultation_files', function (Blueprint $table) {
            if (! Schema::hasColumn('consultation_files', 'legacy_id')) {
                $table->unsignedInteger('legacy_id')->nullable()->after('id');
                $table->string('legacy_table', 32)->nullable()->after('legacy_id');
                $table->index('legacy_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('consultation_orders', function (Blueprint $table) {
            $table->dropIndex(['legacy_id']);
            $table->dropColumn('legacy_id');
        });
        Schema::table('consultation_files', function (Blueprint $table) {
            $table->dropIndex(['legacy_id']);
            $table->dropColumn(['legacy_id', 'legacy_table']);
        });
    }
};
