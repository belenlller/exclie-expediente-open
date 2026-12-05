<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('doctor_resources', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('organization_id')->constrained('organizations')->onDelete('cascade');
            $table->string('name', 255);
            $table->text('description')->nullable();
            $table->enum('category', [
                'diet',              // Dietas
                'recommendation',    // Recomendaciones generales
                'format',            // Formatos y documentos PDF
                'template',          // Plantillas de texto
                'indication',        // Indicaciones pre/post operatorias
                'letter',            // Cartas médicas
                'other',              // Otros
            ])->default('other');
            $table->longText('content')->nullable(); // Texto/JSON del contenido
            $table->foreignId('file_id')->nullable()->constrained('stored_files')->onDelete('set null');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('usage_count')->default(0); // Contador de uso
            $table->json('tags')->nullable(); // Etiquetas para búsqueda
            $table->timestamps();
            $table->softDeletes();

            // Índices
            $table->index(['user_id', 'category'], 'idx_user_category');
            $table->index(['organization_id', 'category'], 'idx_org_category');
            $table->index('is_active');
            $table->fullText('name'); // Para búsqueda por nombre
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('doctor_resources');
    }
};
