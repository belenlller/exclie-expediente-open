<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Sistema de compartir información del paciente con médicos externos.
     * El paciente puede compartir información seleccionada con múltiples médicos.
     */
    public function up(): void
    {
        Schema::create('patient_shares', function (Blueprint $table) {
            $table->id();

            // El paciente que comparte su información (puede ser NULL si es un paciente sin cuenta de usuario)
            $table->foreignId('patient_id')->constrained('patients')->onDelete('cascade');
            $table->foreignId('patient_user_id')->nullable()->constrained('users')->nullOnDelete();

            // El médico con quien se comparte (puede ser un usuario existente o invitación pendiente)
            $table->foreignId('doctor_id')->nullable()->constrained('users')->nullOnDelete();

            // Token único para compartir y para invitaciones a médicos no registrados
            $table->string('share_token', 64)->unique();

            // Información de contacto del médico (para invitaciones)
            $table->string('doctor_email')->nullable();
            $table->string('doctor_name')->nullable();
            $table->string('doctor_phone')->nullable();

            // Estado del compartir
            $table->enum('status', ['pending', 'active', 'revoked', 'expired'])->default('pending');

            // Qué información se comparte (JSON array de categorías)
            $table->json('shared_categories')->nullable();
            /*
             * Categorías disponibles:
             * - diagnoses: Diagnósticos
             * - studies: Estudios/Resultados
             * - prescriptions: Recetas
             * - antecedents: Antecedentes
             * - study_links: Enlaces de estudios
             * - orders: Solicitudes (laboratorio, radiología)
             *
             * NO incluye:
             * - consultations: Datos completos de la consulta
             */

            // Mensaje personalizado del paciente
            $table->text('message')->nullable();

            // Fecha de aceptación
            $table->timestamp('accepted_at')->nullable();

            // Fecha de expiración (opcional)
            $table->timestamp('expires_at')->nullable();

            // Fecha de revocación
            $table->timestamp('revoked_at')->nullable();

            $table->timestamps();

            // Índices para búsquedas eficientes
            $table->index('share_token');
            $table->index('status');
            $table->index('patient_id');
            $table->index('doctor_id');
            $table->index('doctor_email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_shares');
    }
};
