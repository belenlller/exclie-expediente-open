<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega clasificación COFEPRIS de medicamentos controlados (Grupos I-V) a:
 *   - medications              (catálogo organizacional, master)
 *   - consultation_prescriptions (snapshot inmutable por receta — NOM-004)
 *
 * Por qué ambos: el catálogo puede actualizarse después de emitida una receta;
 * la clasificación congelada en consultation_prescriptions garantiza que la
 * receta histórica no cambie de comportamiento al imprimirse otra vez.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medications', function (Blueprint $table) {
            $table->enum('controlled_group', ['I', 'II', 'III', 'IV', 'V'])
                ->nullable()
                ->after('source')
                ->comment('Grupo COFEPRIS de medicamentos controlados. Null = no controlado.');
            $table->index('controlled_group', 'idx_med_controlled_group');
        });

        Schema::table('consultation_prescriptions', function (Blueprint $table) {
            $table->enum('controlled_group', ['I', 'II', 'III', 'IV', 'V'])
                ->nullable()
                ->after('presentation')
                ->comment('Grupo COFEPRIS al momento de emitir la receta (snapshot inmutable).');
            $table->index('controlled_group', 'idx_cp_controlled_group');
        });
    }

    public function down(): void
    {
        Schema::table('consultation_prescriptions', function (Blueprint $table) {
            $table->dropIndex('idx_cp_controlled_group');
            $table->dropColumn('controlled_group');
        });

        Schema::table('medications', function (Blueprint $table) {
            $table->dropIndex('idx_med_controlled_group');
            $table->dropColumn('controlled_group');
        });
    }
};
