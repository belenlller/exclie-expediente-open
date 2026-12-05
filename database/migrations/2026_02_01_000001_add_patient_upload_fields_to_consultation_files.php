<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Agrega campos necesarios para que pacientes puedan subir archivos
     * y distinguirlos de los archivos subidos por médicos.
     */
    public function up(): void
    {
        Schema::table('consultation_files', function (Blueprint $table) {
            // Quién subió el archivo (para auditoría)
            $table->foreignId('uploaded_by_user_id')
                ->nullable()
                ->after('file_size')
                ->constrained('users')
                ->onDelete('set null')
                ->comment('Usuario que subió el archivo (médico o paciente)');

            // Categoría del documento
            $table->enum('category', [
                'receta',           // Receta médica (solo médico)
                'resultado_lab',    // Resultado de laboratorio
                'estudio_gabinete', // Estudio de gabinete (RX, USG, etc.)
                'nota_medica',      // Nota médica (solo médico)
                'consentimiento',   // Consentimiento informado
                'admin',           // Documentos administrativos
                'otro',            // Otros documentos
            ])
                ->default('otro')
                ->after('uploaded_by_user_id')
                ->comment('Categoría del documento médico');

            // Indicador si fue subido por el paciente
            $table->boolean('uploaded_by_patient')
                ->default(false)
                ->after('category')
                ->comment('Indica si el archivo fue subido por el paciente');

            // Descripción opcional
            $table->text('description')
                ->nullable()
                ->after('uploaded_by_patient')
                ->comment('Descripción del archivo proporcionada por quien lo sube');

            // Fecha del estudio/resultado (puede ser diferente a created_at)
            $table->date('document_date')
                ->nullable()
                ->after('description')
                ->comment('Fecha real del documento/estudio');

            // Índices para optimizar consultas
            $table->index('uploaded_by_user_id', 'idx_files_uploader');
            $table->index('category', 'idx_files_category');
            $table->index('uploaded_by_patient', 'idx_files_patient_upload');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('consultation_files', function (Blueprint $table) {
            $table->dropIndex('idx_files_uploader');
            $table->dropIndex('idx_files_category');
            $table->dropIndex('idx_files_patient_upload');

            $table->dropForeign(['uploaded_by_user_id']);
            $table->dropColumn([
                'uploaded_by_user_id',
                'category',
                'uploaded_by_patient',
                'description',
                'document_date',
            ]);
        });
    }
};
