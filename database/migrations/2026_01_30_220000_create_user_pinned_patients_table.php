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
        Schema::create('user_pinned_patients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('patient_id')->constrained()->onDelete('cascade');
            $table->string('status')->default('Nuevo'); // Critico, Estable, Observación, Nuevo
            $table->text('reason')->nullable(); // Razón del seguimiento
            $table->integer('sort_order')->default(0); // Para ordenar los fijados
            $table->timestamps();

            // Un usuario no puede fijar el mismo paciente dos veces
            $table->unique(['user_id', 'patient_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_pinned_patients');
    }
};
