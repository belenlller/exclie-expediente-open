<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consultations', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->dateTime('consulted_at');
            $table->enum('visit_kind', ['PRIMERA_VEZ', 'SUBSECUENTE'])->default('PRIMERA_VEZ');
            $table->string('clinic_or_hospital', 191)->nullable();
            $table->decimal('consult_charge', 10, 2)->nullable();

            $table->integer('pulse')->nullable();
            $table->smallInteger('bp_systolic')->nullable();
            $table->smallInteger('bp_diastolic')->nullable();
            $table->smallInteger('respiratory_rate')->nullable();
            $table->decimal('temperature_c', 4, 1)->nullable();
            $table->unsignedTinyInteger('oxygen_saturation')->nullable();
            $table->smallInteger('glucose_mg_dl')->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->decimal('height_m', 4, 2)->nullable();
            $table->decimal('bmi', 4, 1)->nullable();

            $table->string('reason', 191)->nullable();
            $table->longText('subjective')->nullable();
            $table->longText('objective')->nullable();
            $table->longText('assessment')->nullable();
            $table->longText('plan')->nullable();
            $table->longText('extra_notes')->nullable();
            $table->longText('review_of_systems')->nullable();
            $table->longText('physical_exam')->nullable();

            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['patient_id', 'consulted_at']);
            $table->index(['organization_id', 'consulted_at']);
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consultations');
    }
};
