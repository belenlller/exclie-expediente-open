<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dermatome_assessment_marks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('dermatome_assessment_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('dermatome_id')
                ->constrained();

            $table->enum('side', [
                'anterior', 'posterior', 'both',
                'left', 'right',
                'left_anterior', 'right_anterior',
                'left_posterior', 'right_posterior',
            ])->default('both');

            $table->string('color', 7);
            $table->unsignedTinyInteger('pain_level');  // validar 0..10 en FormRequest
            $table->enum('pain_type', [
                'urente',
                'punzante',
                'electrico',
                'sordo',
                'opresivo',
                'tirante',
                'pulsante',
                'lacerante',
                'frio',
                'hormigueo',
                'otro',
            ]);
            $table->string('notes', 500)->nullable();

            $table->timestamps();

            $table->index('dermatome_assessment_id');
            $table->index('dermatome_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dermatome_assessment_marks');
    }
};
