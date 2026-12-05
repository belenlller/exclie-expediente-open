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
        Schema::create('psychology_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->onDelete('cascade');
            $table->text('family_history')->nullable(); // Antecedentes Heredofamiliares
            $table->text('medical_history')->nullable(); // Antecedentes Personales Patológicos
            $table->text('substance_use')->nullable(); // Uso de sustancias (Alcohol, Tabaco, Drogas)
            $table->text('social_history')->nullable(); // Antecedentes Personales No Patológicos / Historia Social
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('psychology_histories');
    }
};
