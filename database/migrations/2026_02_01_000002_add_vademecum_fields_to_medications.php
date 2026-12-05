<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Agrega campos del Vademécum Visual a la tabla medications existente
     */
    public function up(): void
    {
        Schema::table('medications', function (Blueprint $table) {
            // Renombrar 'name' a 'commercial_name' para claridad
            // Nota: No renombramos para mantener compatibilidad, solo agregamos alias en el modelo

            // Campos nuevos para Vademécum Visual
            $table->string('image_url')
                ->nullable()
                ->after('notes')
                ->comment('URL de la imagen de la caja del medicamento');

            $table->enum('source', ['manual', 'google_images', 'plm', 'cofepris'])
                ->default('manual')
                ->after('image_url')
                ->comment('Origen de los datos: manual, Google Images, PLM, COFEPRIS');

            $table->string('laboratory')
                ->nullable()
                ->after('source')
                ->comment('Laboratorio fabricante');

            $table->json('tags')
                ->nullable()
                ->after('laboratory')
                ->comment('Tags para búsqueda: ["analgesico", "antipiretico"]');

            $table->boolean('is_active')
                ->default(true)
                ->after('tags')
                ->comment('Si el medicamento está activo en el sistema');

            $table->foreignId('created_by_user_id')
                ->nullable()
                ->after('is_active')
                ->constrained('users')
                ->onDelete('set null')
                ->comment('Usuario que registró el medicamento');

            // Índices adicionales
            $table->index('is_active', 'idx_med_active');
            $table->index('source', 'idx_med_source');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('medications', function (Blueprint $table) {
            $table->dropIndex('idx_med_active');
            $table->dropIndex('idx_med_source');

            $table->dropForeign(['created_by_user_id']);
            $table->dropColumn([
                'image_url',
                'source',
                'laboratory',
                'tags',
                'is_active',
                'created_by_user_id',
            ]);
        });
    }
};
