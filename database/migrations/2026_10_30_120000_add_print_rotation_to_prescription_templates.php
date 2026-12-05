<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Giro para la impresora en hojas pre-impresas: 0 (sin girar), 90 (a la derecha) o 270 (a la
 * izquierda). Con giro, el PDF sale con la página de pie y el texto ya girado, para impresoras
 * que meten la media carta por el lado corto (una médica usuaria, 2026-10-20: la receta salía girada
 * sobre el membrete). Las plantillas existentes quedan en 0 e imprimen igual que antes. Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('prescription_templates', 'print_rotation')) {
            return;
        }

        Schema::table('prescription_templates', function (Blueprint $table) {
            $table->unsignedSmallInteger('print_rotation')->default(0)->after('offset_y_pt');
        });
    }

    public function down(): void
    {
        Schema::table('prescription_templates', function (Blueprint $table) {
            $table->dropColumn('print_rotation');
        });
    }
};
