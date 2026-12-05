<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Tabla pivote para relación many-to-many entre médicos y pacientes.
     * Soporta el modelo de "Expediente Compartido" donde un paciente puede
     * ser tratado por múltiples médicos.
     */
    public function up(): void
    {
        Schema::create('doctor_patient', function (Blueprint $table) {
            $table->id();

            // Claves foráneas
            $table->foreignId('patient_id')
                ->constrained('patients')
                ->onDelete('cascade')
                ->comment('Paciente que recibe atención médica');

            $table->foreignId('user_id')
                ->constrained('users')
                ->onDelete('cascade')
                ->comment('Médico que tiene acceso al expediente');

            // Rol en la relación médico-paciente
            $table->enum('role', ['owner', 'guest', 'consultant'])
                ->default('owner')
                ->comment('owner=responsable principal, guest=acceso temporal, consultant=segunda opinión');

            // Permisos granulares (JSON para flexibilidad futura)
            $table->json('permissions')
                ->nullable()
                ->comment('Permisos específicos: ver_notas, editar_diagnosticos, etc.');

            // Fechas de acceso (para accesos temporales)
            $table->timestamp('access_granted_at')
                ->useCurrent()
                ->comment('Cuándo se otorgó el acceso');

            $table->timestamp('access_expires_at')
                ->nullable()
                ->comment('Fecha de expiración para accesos temporales');

            // Metadatos
            $table->text('notes')
                ->nullable()
                ->comment('Notas sobre la relación (ej: "Referido por Dr. García")');

            $table->foreignId('granted_by_user_id')
                ->nullable()
                ->constrained('users')
                ->onDelete('set null')
                ->comment('Usuario que otorgó el acceso (para auditoría)');

            $table->timestamps();

            // Índices para optimizar consultas
            $table->unique(['patient_id', 'user_id'], 'unique_doctor_patient');
            $table->index(['user_id', 'role'], 'idx_user_role');
            $table->index('access_expires_at', 'idx_access_expiry');
        });

        // Agregar índice a patients.created_by_user_id para auditoría
        Schema::table('patients', function (Blueprint $table) {
            $table->index('created_by_user_id', 'idx_patients_creator');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropIndex('idx_patients_creator');
        });

        Schema::dropIfExists('doctor_patient');
    }
};
