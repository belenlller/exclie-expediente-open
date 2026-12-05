<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subdominios del instrumento (child de questionnaire_instruments).
 *
 * Los dominios (Comunicación, Vida Diaria, ...) se representan como columnas
 * (domain_code / domain_name) para mantener el nivel instrumento → subdominio → ítem.
 * La conducta problemática vive aquí con kind='problem_behavior' y sus flags.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_subdomains', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instrument_id')
                ->constrained('questionnaire_instruments')
                ->cascadeOnDelete();

            $table->string('domain_code');                 // COM, VD, SOC, MOT, PB
            $table->string('domain_name');
            $table->string('code');                         // REC, EXP, ..., PB_A
            $table->string('name');
            $table->string('label')->nullable();
            $table->string('kind')->default('adaptive');    // adaptive | problem_behavior
            $table->unsignedSmallInteger('item_count')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);

            // Puntos de inicio por edad: [{age_min, age_max, start_item}]
            $table->json('start_points')->nullable();

            // Flags de conducta problemática
            $table->boolean('is_problem_behavior')->default(false);
            $table->boolean('separate_index')->default(false);
            $table->boolean('reverse_meaning')->default(false);
            $table->boolean('excluded_from_abc')->default(false);

            $table->string('scale_default')->nullable();    // standard | yes_no | problem

            $table->timestamps();

            $table->unique(['instrument_id', 'code']);
            $table->index('instrument_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_subdomains');
    }
};
