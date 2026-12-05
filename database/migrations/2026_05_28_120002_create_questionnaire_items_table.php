<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ítems del subdominio (leaf de questionnaire_subdomains).
 *
 * scale: standard (2/1/0) | yes_no (2/0, sin 1) | problem (2/1/0, semántica invertida).
 * help: texto de ayuda "Marca 2 si hacía esto cuando era más joven…" (NO escala especial).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subdomain_id')
                ->constrained('questionnaire_subdomains')
                ->cascadeOnDelete();

            $table->unsignedSmallInteger('number');
            $table->text('text');
            $table->string('scale')->default('standard');   // standard | yes_no | problem
            $table->text('help')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);

            $table->timestamps();

            $table->unique(['subdomain_id', 'number']);
            $table->index('subdomain_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_items');
    }
};
