<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo de organización. 'clinic' (default, todas las existentes) o
 * 'patient_personal': expediente personal de un paciente que se registró solo
 * (aislado: ningún médico lo ve hasta que el paciente lo comparta).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('organizations', 'kind')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->string('kind', 30)->default('clinic')->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('organizations', 'kind')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->dropIndex(['kind']);
                $table->dropColumn('kind');
            });
        }
    }
};
