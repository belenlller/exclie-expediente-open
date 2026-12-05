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
        Schema::table('prescription_templates', function (Blueprint $table) {
            $table->enum('type', ['prescription', 'insurance_report'])
                ->default('prescription')
                ->after('name')
                ->comment('Tipo de documento: receta o informe de aseguradora');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('prescription_templates', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
