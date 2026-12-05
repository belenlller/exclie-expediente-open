<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motivo de cada edición de una consulta (trazabilidad NOM-004/NOM-024). Desde 2026-10-02 las consultas
 * se pueden editar sin límite de días, siempre con la versión previa completa y, pasadas 24 h, con motivo.
 * Aditiva.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultation_versions', function (Blueprint $table) {
            $table->text('edit_reason')->nullable()->after('edited_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('consultation_versions', function (Blueprint $table) {
            $table->dropColumn('edit_reason');
        });
    }
};
