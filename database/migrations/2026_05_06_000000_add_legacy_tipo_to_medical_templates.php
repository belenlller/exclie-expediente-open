<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_templates', function (Blueprint $table) {
            $table->unsignedTinyInteger('legacy_tipo')->nullable()->after('type');
            $table->index('legacy_tipo');
        });
    }

    public function down(): void
    {
        Schema::table('medical_templates', function (Blueprint $table) {
            $table->dropIndex(['legacy_tipo']);
            $table->dropColumn('legacy_tipo');
        });
    }
};
