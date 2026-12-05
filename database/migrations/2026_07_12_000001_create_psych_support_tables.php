<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * IA psicológica del paciente (revisión de producto):
     *
     * - patient_ai_consents: consentimiento EXPLÍCITO y VERSIONADO por módulo
     *   de IA del portal ('psicologico', 'mip'). Sin fila vigente, el módulo
     *   no responde. user_id = quién consintió (el paciente o su tutor).
     *
     * - psych_crisis_flags: bandera de crisis para el médico tratante — SOLO
     *   el hecho (nivel + fecha + conversación), NUNCA el contenido de la
     *   plática. El registro psicológico queda sellado (futuro rol Psicólogo).
     */
    public function up(): void
    {
        Schema::create('patient_ai_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('module', 32);
            $table->string('version', 32);
            $table->timestamp('granted_at');
            $table->timestamps();

            $table->unique(['patient_id', 'module', 'version']);
        });

        Schema::create('psych_crisis_flags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('conversation_id', 64)->nullable();
            $table->string('level', 16);
            $table->timestamp('detected_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'detected_at']);
            $table->index(['organization_id', 'acknowledged_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('psych_crisis_flags');
        Schema::dropIfExists('patient_ai_consents');
    }
};
