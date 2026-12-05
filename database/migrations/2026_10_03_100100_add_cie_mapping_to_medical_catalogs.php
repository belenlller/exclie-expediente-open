<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dx personal con equivalencia CIE (auditoría 2026-10-02: solo 33 % de las consultas tenía Dx
 * codificado). Un diagnóstico PERSONAL puede apuntar a su código oficial CIE-10 / CIE-11.
 * Solo aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_catalogs', function (Blueprint $table) {
            if (! Schema::hasColumn('medical_catalogs', 'mapped_cie10_code')) {
                $table->string('mapped_cie10_code', 20)->nullable();
                $table->string('mapped_cie11_code', 30)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('medical_catalogs', function (Blueprint $table) {
            $table->dropColumn(['mapped_cie10_code', 'mapped_cie11_code']);
        });
    }
};
