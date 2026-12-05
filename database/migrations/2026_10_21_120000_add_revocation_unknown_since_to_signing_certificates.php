<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Re-chequeo OCSP diario (Cumplimiento 2026, Fase 2 incremento 6): desde cuándo el OCSP del SAT no da respuesta. Aditiva. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('signing_certificates') && ! Schema::hasColumn('signing_certificates', 'revocation_unknown_since')) {
            Schema::table('signing_certificates', function (Blueprint $table) {
                $table->dateTime('revocation_unknown_since')->nullable()->after('revocation_checked_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('signing_certificates', 'revocation_unknown_since')) {
            Schema::table('signing_certificates', fn (Blueprint $table) => $table->dropColumn('revocation_unknown_since'));
        }
    }
};
