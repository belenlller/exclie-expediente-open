<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sandbox efímero de demo (plan 2026-07-29): cada visitante que entra por el
 * botón del login recibe su PROPIA organización desechable. Puede usar todo el
 * sistema —incluida la IA— y al expirar se borra completo: nada persiste y dos
 * evaluadores simultáneos nunca se pisan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demo_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 20)->comment('medico | paciente');
            // Org y usuario efímeros. Se ponen en NULL al limpiar (no cascade):
            // la fila de la sesión SOBREVIVE al borrado para conservar el lead
            // capturado y la métrica de uso de la demo.
            $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Paciente protagonista del escenario (para el switch médico↔paciente).
            $table->unsignedBigInteger('patient_id')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('cleaned_at')->nullable();
            // Trazabilidad y rate limiting (puerta pública).
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            // Captura de lead al final de la sesión (fase 4).
            $table->string('lead_name', 120)->nullable();
            $table->string('lead_email', 190)->nullable();
            $table->string('lead_specialty', 120)->nullable();
            $table->timestamp('lead_captured_at')->nullable();
            $table->timestamps();

            $table->index(['expires_at', 'cleaned_at'], 'demo_sess_expiry_idx');
            $table->index(['ip', 'created_at'], 'demo_sess_ip_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demo_sessions');
    }
};
