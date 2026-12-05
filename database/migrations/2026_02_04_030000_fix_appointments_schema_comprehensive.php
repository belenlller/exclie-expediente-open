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
        Schema::table('appointments', function (Blueprint $table) {
            // Ensure patient_id is nullable
            $table->unsignedBigInteger('patient_id')->nullable()->change();

            // Ensure patient_name exists
            if (! Schema::hasColumn('appointments', 'patient_name')) {
                $table->string('patient_name')->nullable()->after('patient_id');
            }

            // Ensure status has default
            $table->string('status')->default('scheduled')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // One-way fix
    }
};
