<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_images', function (Blueprint $table) {
            $table->unsignedInteger('legacy_id')->nullable()->after('id');
            $table->string('legacy_drive_filename', 255)->nullable()->after('legacy_id');
            $table->index('legacy_id');
        });
    }

    public function down(): void
    {
        Schema::table('consultation_images', function (Blueprint $table) {
            $table->dropIndex(['legacy_id']);
            $table->dropColumn(['legacy_id', 'legacy_drive_filename']);
        });
    }
};
