<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla para tracking de qué recursos del médico se aplicaron a qué pacientes.
     * Permite mantener historial de uso y estadísticas.
     */
    public function up(): void
    {
        Schema::create('patient_resource_applications', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('patient_id')->constrained('patients')->onDelete('cascade');
            $table->foreignId('consultation_id')->nullable()->constrained('consultations')->onDelete('set null');
            $table->foreignId('doctor_resource_id')->constrained('doctor_resources')->onDelete('cascade');
            $table->foreignId('applied_by_user_id')->constrained('users')->onDelete('cascade');
            $table->text('custom_notes')->nullable(); // Notas personalizadas al aplicar
            $table->timestamp('applied_at');
            $table->timestamps();

            // Índices
            $table->index(['patient_id', 'applied_at'], 'idx_patient_applied');
            $table->index('doctor_resource_id', 'idx_resource');
            $table->index('consultation_id', 'idx_consultation');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_resource_applications');
    }
};
