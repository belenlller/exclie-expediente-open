<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Day 5 — COFEPRIS traceability fields for vaccines.
 *
 * All nullable to preserve existing vaccine records.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_vaccines', function (Blueprint $table) {
            $table->string('lot_number', 100)->nullable()->after('notes');
            $table->date('expiry_date')->nullable()->after('lot_number');
            $table->string('manufacturer', 255)->nullable()->after('expiry_date');
            $table->string('vaccine_code', 50)->nullable()->after('manufacturer');
        });
    }

    public function down(): void
    {
        Schema::table('consultation_vaccines', function (Blueprint $table) {
            $table->dropColumn(['lot_number', 'expiry_date', 'manufacturer', 'vaccine_code']);
        });
    }
};
