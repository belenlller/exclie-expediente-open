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
        Schema::create('tax_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->onDelete('cascade');
            $table->string('tax_id')->comment('RFC - Registro Federal de Contribuyentes');
            $table->string('legal_name')->comment('Razón Social');
            $table->string('tax_regimen')->nullable()->comment('Régimen Fiscal');
            $table->string('zip_code', 10)->nullable()->comment('Código Postal Fiscal');
            $table->string('email')->nullable()->comment('Email para facturación');
            $table->text('address')->nullable()->comment('Dirección fiscal completa');
            $table->timestamps();

            // Indexes
            $table->index('patient_id');
            $table->index('tax_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tax_profiles');
    }
};
