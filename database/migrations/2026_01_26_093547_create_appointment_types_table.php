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
        Schema::create('appointment_types', function (Blueprint $table) {
            $table->id();

            // Owner (doctor/user)
            $table->foreignId('user_id')
                ->constrained('users')
                ->onDelete('cascade')
                ->comment('Médico dueño del tipo de cita');

            // Type details
            $table->string('name')
                ->comment('Nombre del tipo (ej: Consulta de primera vez)');

            $table->string('color', 7)
                ->default('#3788d8')
                ->comment('Color en formato hex (#RRGGBB)');

            $table->integer('duration')
                ->default(30)
                ->comment('Duración por defecto en minutos');

            $table->integer('order')
                ->default(0)
                ->comment('Orden de visualización en el sidebar');

            $table->timestamps();

            // Indexes
            $table->index(['user_id', 'order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointment_types');
    }
};
