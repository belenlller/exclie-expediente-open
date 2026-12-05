<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Plantillas "solo texto" para hojas pre-impresas (membretadas o formatos de laboratorio).
 *
 * Cuando `paper_width_pt` tiene valor, la plantilla se imprime en modo overlay: tamaño de hoja
 * exacto, coordenadas en puntos (1/72 in) y sin fondo. Las plantillas existentes quedan en NULL
 * y siguen imprimiendo exactamente igual que antes. Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescription_templates', function (Blueprint $table) {
            $table->string('paper_preset', 40)->nullable()->after('is_active');
            $table->decimal('paper_width_pt', 7, 2)->nullable()->after('paper_preset');
            $table->decimal('paper_height_pt', 7, 2)->nullable()->after('paper_width_pt');
            $table->decimal('offset_x_pt', 6, 2)->default(0)->after('paper_height_pt');
            $table->decimal('offset_y_pt', 6, 2)->default(0)->after('offset_x_pt');
            $table->boolean('print_background')->default(true)->after('offset_y_pt');
        });
    }

    public function down(): void
    {
        Schema::table('prescription_templates', function (Blueprint $table) {
            $table->dropColumn(['paper_preset', 'paper_width_pt', 'paper_height_pt', 'offset_x_pt', 'offset_y_pt', 'print_background']);
        });
    }
};
