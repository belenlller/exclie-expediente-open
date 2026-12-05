<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            if (! Schema::hasColumn('consultations', 'specialty_code')) {
                $table->string('specialty_code', 50)->nullable()->index()->after('physical_exam');
            }
            if (! Schema::hasColumn('consultations', 'specialty_data')) {
                $table->json('specialty_data')->nullable()->after('specialty_code');
            }
            if (! Schema::hasColumn('consultations', 'specialty_visual_data')) {
                $table->json('specialty_visual_data')->nullable()->after('specialty_data');
            }
        });
    }

    public function down(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $cols = [];
            foreach (['specialty_code', 'specialty_data', 'specialty_visual_data'] as $c) {
                if (Schema::hasColumn('consultations', $c)) {
                    $cols[] = $c;
                }
            }
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
