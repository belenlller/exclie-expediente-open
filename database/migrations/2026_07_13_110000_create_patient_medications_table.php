<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Medicamentos AUTO-REGISTRADOS por el paciente (app móvil, estilo Apple
     * Health "Agregar un medicamento"). CAPA REPORTADA — no es la receta legal
     * del médico. Flujo: nombre → tipo → dosis → frecuencia → horarios.
     * El médico los ve marcados "reportado por el paciente".
     */
    public function up(): void
    {
        Schema::create('patient_medications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');                 // "Aspirina"
            $table->string('form', 40)->nullable(); // cápsula, pastilla, líquido, tópico, inyección...
            $table->string('strength', 60)->nullable(); // "100 mg"
            $table->string('frequency', 80)->nullable(); // "cada 24 horas", "según necesidad"
            $table->json('schedule_times')->nullable();  // ["08:00","20:00"]
            $table->boolean('reminders')->default(false);
            $table->text('notes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('started_at')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_medications');
    }
};
