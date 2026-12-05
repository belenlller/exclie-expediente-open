<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mx_postal_codes', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->bigIncrements('id');
            $table->char('postal_code', 5)->index();
            $table->foreignId('state_id')->constrained('mx_states')->cascadeOnDelete();
            $table->foreignId('municipality_id')->constrained('mx_municipalities')->cascadeOnDelete();
            $table->string('settlement', 191);
            $table->string('settlement_type', 64)->nullable();
            $table->string('city', 128)->nullable();
            $table->string('zone_type', 32)->nullable();
            $table->timestamps();

            $table->index(['state_id', 'municipality_id']);
            $table->unique(['postal_code', 'settlement', 'municipality_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mx_postal_codes');
    }
};
