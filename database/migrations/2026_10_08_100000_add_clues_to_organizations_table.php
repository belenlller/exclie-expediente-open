<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M-005 (GIIS-B015, var 1 CLUES): clave CLUES del establecimiento por organización.
 * Aditiva y nullable: las organizaciones existentes quedan en NULL y el exportador SINBA
 * sigue aceptando --clues como respaldo. Formato oficial = 11 caracteres alfanuméricos.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('organizations', 'clues')) {
            return;
        }

        Schema::table('organizations', function (Blueprint $table) {
            $table->string('clues', 11)->nullable()->after('rfc');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('organizations', 'clues')) {
            Schema::table('organizations', function (Blueprint $table) {
                $table->dropColumn('clues');
            });
        }
    }
};
