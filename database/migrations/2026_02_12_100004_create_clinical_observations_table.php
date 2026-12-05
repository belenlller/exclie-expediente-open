<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinical_observations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('patient_id')->constrained('patients')->cascadeOnDelete();
            $table->foreignId('consultation_id')->constrained('consultations')->cascadeOnDelete();
            $table->foreignId('observation_type_id')->constrained('observation_types')->cascadeOnDelete();
            $table->decimal('value_number', 12, 4)->nullable();
            $table->text('value_text')->nullable();
            $table->json('value_json')->nullable();
            $table->dateTime('recorded_at')->useCurrent();
            $table->timestamps();

            $table->index(['patient_id', 'observation_type_id', 'recorded_at'], 'co_patient_type_recorded_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_observations');
    }
};
