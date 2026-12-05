<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Versionado no destructivo de consultas (NOM-024 numeral 3.42:
     * el registro de auditoría debe permitir reconstruir la información
     * a estados anteriores). Cada edición dentro de la ventana guarda
     * el snapshot PREVIO completo de la consulta y sus hijos.
     */
    public function up(): void
    {
        Schema::create('consultation_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('consultation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->longText('snapshot'); // JSON: consulta + diagnósticos, recetas, órdenes, vacunas, etc.
            $table->foreignId('edited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->unique(['consultation_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultation_versions');
    }
};
