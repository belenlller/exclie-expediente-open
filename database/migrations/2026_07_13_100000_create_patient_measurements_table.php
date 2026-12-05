<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mediciones auto-reportadas por el paciente (app móvil, "Mi Salud").
     * CAPA REPORTADA: NO es el registro clínico legal. El médico las ve y
     * decide validar (PLAN_PORTAL_PACIENTE §2). `source` marca el origen;
     * `validated_*` para la futura bandeja de validación.
     */
    public function up(): void
    {
        Schema::create('patient_measurements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 32);          // bp, glucose, weight, pulse, sat, temp
            $table->decimal('value', 8, 2)->nullable();     // valor principal
            $table->decimal('value2', 8, 2)->nullable();    // p.ej. diastólica en PA
            $table->string('unit', 16)->nullable();
            $table->timestamp('measured_at');
            $table->string('source', 20)->default('patient'); // patient | device | doctor
            $table->timestamp('validated_at')->nullable();
            $table->foreignId('validated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'type', 'measured_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_measurements');
    }
};
