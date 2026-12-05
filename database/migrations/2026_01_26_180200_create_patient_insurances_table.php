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
        Schema::create('patient_insurances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->onDelete('cascade');

            // Insurance company information
            $table->string('insurance_company'); // e.g., 'AXA', 'GNP', 'MetLife', etc.
            $table->string('policy_number')->nullable(); // Número de póliza
            $table->string('certificate_number')->nullable(); // Número de certificado

            // Additional insurance details
            $table->string('plan_type')->nullable(); // Tipo de plan (Básico, Plus, Premium, etc.)
            $table->date('effective_date')->nullable(); // Fecha de inicio de vigencia
            $table->date('expiration_date')->nullable(); // Fecha de vencimiento

            // Status
            $table->boolean('is_active')->default(true);

            // Notes
            $table->text('notes')->nullable(); // Notas adicionales sobre la póliza

            $table->timestamps();
            $table->softDeletes();

            // Indexes
            $table->index('patient_id');
            $table->index('insurance_company');
            $table->index('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('patient_insurances');
    }
};
