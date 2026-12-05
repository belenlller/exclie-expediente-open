<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mx_municipalities', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->foreignId('state_id')->constrained('mx_states')->cascadeOnDelete();
            $table->char('inegi_code', 3);
            $table->string('name', 128);
            $table->timestamps();

            $table->index('state_id');
            $table->unique(['state_id', 'inegi_code']);
            $table->index(['state_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mx_municipalities');
    }
};
